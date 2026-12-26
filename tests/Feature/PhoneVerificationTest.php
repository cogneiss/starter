<?php

declare(strict_types=1);

use App\Actions\CreateUser;
use App\Contracts\SmsSender;
use App\Models\ImpersonationLog;
use App\Models\Organization;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Impersonation;
use App\Support\Sms\LogSmsSender;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

final class RecordingSmsSender implements SmsSender
{
    /** @var list<array{to: string, message: string}> */
    public array $sent = [];

    public bool $available = true;

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function send(string $to, string $message): void
    {
        $this->sent[] = ['to' => $to, 'message' => $message];
    }

    public function code(): string
    {
        preg_match('/code: (\d{6})/', array_last($this->sent)['message'], $matches);

        return $matches[1];
    }
}

beforeEach(function (): void {
    config()->set('phone.verification.enabled', true);
    $this->sender = new RecordingSmsSender;
    $this->app->instance(SmsSender::class, $this->sender);
    $this->user = User::factory()->forOrganization(Organization::factory()->create())->create(['phone' => '+31612345678']);
    Cache::flush();
});

function sendCode(mixed $test, ?User $user = null): TestResponse
{
    $test->flushSession();
    resolve(Factory::class)->forgetGuards();

    return $test->actingAs($user ?? $test->user)->fromRoute('user-profile.edit')->post(route('phone-code.store'));
}

function verifyCode(mixed $test, string $code): TestResponse
{
    return $test->actingAs($test->user)->fromRoute('user-profile.edit')->post(route('phone-verification.store'), ['code' => $code]);
}

it('is off by default: no prop, 404 routes', function (): void {
    config()->set('phone.verification.enabled', false);

    $this->actingAs($this->user)->get(route('user-profile.edit'))
        ->assertInertia(fn ($page) => $page->where('phoneVerification', null));

    sendCode($this)->assertNotFound();
    verifyCode($this, '123456')->assertNotFound();
});

it('is off when the driver is unavailable', function (): void {
    $this->sender->available = false;

    $this->actingAs($this->user)->get(route('user-profile.edit'))
        ->assertInertia(fn ($page) => $page->where('phoneVerification', null));

    sendCode($this)->assertNotFound();
});

it('shows no prop without a phone', function (): void {
    $this->user->update(['phone' => null]);

    $this->actingAs($this->user)->get(route('user-profile.edit'))
        ->assertInertia(fn ($page) => $page->where('phoneVerification', null));
});

it('throws for an unknown driver name', function (): void {
    $this->app->forgetInstance(SmsSender::class);
    new AppServiceProvider($this->app)->register();
    config()->set('phone.verification.driver', 'nope');

    resolve(SmsSender::class);
})->throws(InvalidArgumentException::class);

it('binds the configured driver', function (): void {
    $this->app->forgetInstance(SmsSender::class);
    new AppServiceProvider($this->app)->register();

    expect(resolve(SmsSender::class))->toBeInstanceOf(LogSmsSender::class);
});

it('sends, verifies and cannot reuse the code', function (): void {
    sendCode($this)->assertSessionDoesntHaveErrors();

    expect($this->sender->sent)->toHaveCount(1)
        ->and($this->sender->sent[0]['to'])->toBe('+31612345678');

    $this->actingAs($this->user)->get(route('user-profile.edit'))
        ->assertInertia(fn ($page) => $page->where('phoneVerification.code_pending', true)->where('phoneVerification.verified', false));

    $code = $this->sender->code();

    verifyCode($this, $code)->assertSessionDoesntHaveErrors();

    expect($this->user->refresh()->phone_verified_at)->not->toBeNull();

    $this->actingAs($this->user)->get(route('user-profile.edit'))
        ->assertInertia(fn ($page) => $page->where('phoneVerification.verified', true)->where('phoneVerification.code_pending', false));

    $this->user->forceFill(['phone_verified_at' => null])->save();

    verifyCode($this, $code)->assertSessionHasErrors(['code' => __('ui.phone.wrong_code')]);
});

it('lets a person made by CreateUser save a number and ask for a code through the log driver', function (): void {
    config()->set('phone.driver', 'log');
    $this->app->instance(SmsSender::class, new LogSmsSender);
    Log::spy();

    $person = resolve(CreateUser::class)->handle(['name' => 'Ada', 'email' => 'ada@example.com'], 'correct-horse-9!', emailVerified: true)->refresh();
    $person->markEmailAsVerified();

    $this->actingAs($person)->fromRoute('user-profile.edit')
        ->patch(route('user-profile.update'), ['name' => $person->name, 'email' => $person->email, 'phone' => '+31 6 1234 5678'])
        ->assertSessionDoesntHaveErrors();

    expect($person->refresh()->phone)->toBe('+31612345678');

    sendCode($this, $person)->assertSessionDoesntHaveErrors();

    Log::shouldHaveReceived('info')->once();
});

it('refuses a wrong code', function (): void {
    sendCode($this);

    verifyCode($this, '000000')->assertSessionHasErrors(['code' => __('ui.phone.wrong_code')]);

    expect($this->user->refresh()->phone_verified_at)->toBeNull();
});

it('refuses a code that is not six digits', function (): void {
    verifyCode($this, '12')->assertSessionHasErrors('code');
});

it('refuses an expired code', function (): void {
    sendCode($this);
    $code = $this->sender->code();

    $this->travel(11)->minutes();

    verifyCode($this, $code)->assertSessionHasErrors(['code' => __('ui.phone.wrong_code')]);
});

it('refuses when the cache was emptied', function (): void {
    sendCode($this);
    $code = $this->sender->code();

    Cache::flush();

    verifyCode($this, $code)->assertSessionHasErrors(['code' => __('ui.phone.wrong_code')]);
});

it('locks after five wrong tries and accepts a new code', function (): void {
    sendCode($this);
    $code = $this->sender->code();

    foreach (range(1, 5) as $ignored) {
        verifyCode($this, '000000')->assertSessionHasErrors(['code' => __('ui.phone.wrong_code')]);
    }

    verifyCode($this, '000001')->assertSessionHasErrors(['code' => __('ui.phone.too_many_tries')]);
    verifyCode($this, $code)->assertSessionHasErrors(['code' => __('ui.phone.too_many_tries')]);

    $this->travel(61)->seconds();
    sendCode($this)->assertSessionDoesntHaveErrors();

    verifyCode($this, $this->sender->code())->assertSessionDoesntHaveErrors();

    expect($this->user->refresh()->phone_verified_at)->not->toBeNull();
});

it('clears the flag when the number changes and keeps it for the same number', function (): void {
    $this->user->forceFill(['phone_verified_at' => now()])->save();

    $this->actingAs($this->user)->fromRoute('user-profile.edit')->patch(route('user-profile.update'), [
        'name' => $this->user->name,
        'email' => $this->user->email,
        'phone' => '+31 6 1234 5678',
    ])->assertSessionDoesntHaveErrors();

    expect($this->user->refresh()->phone_verified_at)->not->toBeNull();

    $this->actingAs($this->user)->fromRoute('user-profile.edit')->patch(route('user-profile.update'), [
        'name' => $this->user->name,
        'email' => $this->user->email,
        'phone' => '+31 6 8765 4321',
    ]);

    expect($this->user->refresh()->phone_verified_at)->toBeNull();
});

it('does not verify a new number with a code sent for the old one', function (): void {
    sendCode($this);
    $code = $this->sender->code();

    $this->user->update(['phone' => '+31687654321']);

    verifyCode($this, $code)->assertSessionHasErrors(['code' => __('ui.phone.wrong_code')]);
});

it('refuses a cooldown at 59 seconds and allows at 61', function (): void {
    sendCode($this)->assertSessionDoesntHaveErrors();

    $this->travel(59)->seconds();
    sendCode($this)->assertSessionHasErrors(['phone' => __('ui.phone.wait', ['seconds' => 1])]);

    $this->travel(2)->seconds();
    sendCode($this)->assertSessionDoesntHaveErrors();

    expect($this->sender->sent)->toHaveCount(2);
});

it('holds the number cap across two users', function (): void {
    config()->set('phone.verification.max_sends_per_number_per_hour', 1);

    $other = User::factory()->forOrganization($this->user->currentOrganization)->create(['phone' => '+31612345678']);

    sendCode($this)->assertSessionDoesntHaveErrors();
    sendCode($this, $other)->assertSessionHasErrors(['phone' => __('ui.phone.too_many')]);

    expect($this->sender->sent)->toHaveCount(1);
});

it('holds the ip cap', function (): void {
    config()->set('phone.verification.max_sends_per_ip_per_day', 1);

    $other = User::factory()->forOrganization($this->user->currentOrganization)->create(['phone' => '+31687654321']);

    sendCode($this)->assertSessionDoesntHaveErrors();
    sendCode($this, $other)->assertSessionHasErrors(['phone' => __('ui.phone.too_many')]);
});

it('holds the day cap', function (): void {
    config()->set('phone.verification.max_sends_per_day', 1);

    $other = User::factory()->forOrganization($this->user->currentOrganization)->create(['phone' => '+31687654321']);

    sendCode($this)->assertSessionDoesntHaveErrors();
    sendCode($this, $other)->assertSessionHasErrors(['phone' => __('ui.phone.too_many')]);
});

it('does not raise the day counter on a request the cooldown refused', function (): void {
    sendCode($this);
    sendCode($this)->assertSessionHasErrors('phone');

    expect(RateLimiter::attempts('phone-code:day'))->toBe(1);
});

it('refuses without a phone, when verified and for a landline, sending nothing', function (): void {
    $this->user->update(['phone' => null]);
    sendCode($this)->assertSessionHasErrors(['phone' => __('ui.phone.nothing_to_verify')]);

    $this->user->update(['phone' => '+31612345678', 'phone_verified_at' => now()]);
    sendCode($this)->assertSessionHasErrors(['phone' => __('ui.phone.nothing_to_verify')]);

    $this->user->update(['phone' => '+441212345678', 'phone_verified_at' => null]);
    sendCode($this)->assertSessionHasErrors(['phone' => __('ui.phone.not_mobile')]);

    expect($this->sender->sent)->toBe([]);
});

it('refuses verification with no code requested when the phone is missing', function (): void {
    $this->user->update(['phone' => null]);

    verifyCode($this, '123456')->assertSessionHasErrors(['code' => __('ui.phone.wrong_code')]);
});

it('answers an impersonator with forbidden and sends a guest to sign in', function (): void {
    $admin = User::factory()->superAdmin()->create();
    $log = ImpersonationLog::factory()->create([
        'impersonator_user_id' => $admin->id,
        'impersonated_user_id' => $this->user->id,
        'organization_id' => $this->user->current_organization_id,
    ]);

    $this->actingAs($this->user)
        ->withSession([Impersonation::USER_KEY => $admin->id, Impersonation::LOG_KEY => $log->id])
        ->post(route('phone-code.store'))
        ->assertForbidden();

    auth()->logout();

    $this->post(route('phone-code.store'))->assertRedirectToRoute('login');
});

it('keeps the phone number and the plain code out of every cache key and value', function (): void {
    sendCode($this);
    $code = $this->sender->code();

    $store = Cache::getStore();
    expect($store)->toBeInstanceOf(ArrayStore::class);

    $reflection = new ReflectionProperty($store, 'storage');
    $dump = serialize($reflection->getValue($store));

    expect($dump)->not->toContain('31612345678')
        ->and($dump)->not->toContain($code);
});
