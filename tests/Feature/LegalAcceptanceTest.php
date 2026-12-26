<?php

declare(strict_types=1);

use App\Actions\DeleteAccount;
use App\Actions\LoadLegalPage;
use App\Actions\RecordLegalAcceptance;
use App\Actions\SeedOrganizationRoles;
use App\Enums\LegalDocument;
use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\LegalAcceptance;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Support\PlatformSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function signupPayload(string $email, array $extra = []): array
{
    return [
        '_friction' => frictionToken(),
        'name' => 'Test User',
        'email' => $email,
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
        'terms' => true,
        ...$extra,
    ];
}

/**
 * @return array<string, string> document value => version stored for the user
 */
function acceptedVersions(User $user): array
{
    return LegalAcceptance::query()->where('user_id', $user->id)->get()
        ->mapWithKeys(fn (LegalAcceptance $row): array => [$row->document->value => $row->version])
        ->all();
}

function expectedVersions(): array
{
    $pages = resolve(LoadLegalPage::class);

    return [
        'terms' => $pages->handle(LegalDocument::Terms)->version,
        'privacy' => $pages->handle(LegalDocument::Privacy)->version,
    ];
}

it('records one row per document on password signup', function (): void {
    $this->post(route('register.store'), signupPayload('pw@example.com'))->assertRedirectToRoute('dashboard');

    $user = User::query()->where('email', 'pw@example.com')->firstOrFail();

    expect(LegalAcceptance::query()->where('user_id', $user->id)->count())->toBe(2)
        ->and(acceptedVersions($user))->toEqual(expectedVersions());
});

it('creates no user when the terms box is not ticked', function (): void {
    $payload = signupPayload('none@example.com');
    unset($payload['terms']);

    $this->fromRoute('register')->post(route('register.store'), $payload)
        ->assertRedirectToRoute('register')
        ->assertSessionHasErrors('terms');

    expect(User::query()->where('email', 'none@example.com')->exists())->toBeFalse()
        ->and(LegalAcceptance::query()->count())->toBe(0);
});

it('stores the file version whatever the request sends', function (): void {
    $this->post(route('register.store'), signupPayload('forged@example.com', ['version' => '1999-01-01', 'document' => 'terms', 'accepted_at' => '1999-01-01']))
        ->assertRedirectToRoute('dashboard');

    $user = User::query()->where('email', 'forged@example.com')->firstOrFail();

    expect(acceptedVersions($user))->toEqual(expectedVersions());
});

it('records both rows for an invitation signup', function (): void {
    resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, SignupMode::InviteOnly->value);
    $invitation = OrganizationInvitation::factory()->create(['email' => 'invited@example.com', 'token' => hash('sha256', 'raw-token')]);
    resolve(SeedOrganizationRoles::class)->handle($invitation->organization);

    $this->post(route('register.store'), signupPayload('invited@example.com', ['invitation' => 'raw-token']))
        ->assertRedirectToRoute('dashboard');

    expect(acceptedVersions(User::query()->where('email', 'invited@example.com')->firstOrFail()))->toEqual(expectedVersions());
});

it('records both rows for a waitlist-approved signup', function (): void {
    resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, SignupMode::Waitlist->value);
    WaitlistEntry::factory()->approved()->create(['email' => 'listed@example.com']);
    $url = URL::temporarySignedRoute('register', now()->addDays(7), ['email' => 'listed@example.com']);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    $this->post(route('register.store'), signupPayload('listed@example.com', ['expires' => $query['expires'], 'signature' => $query['signature']]))
        ->assertRedirectToRoute('dashboard');

    expect(acceptedVersions(User::query()->where('email', 'listed@example.com')->firstOrFail()))->toEqual(expectedVersions());
});

it('records both rows on a first social sign-in and none on the second', function (): void {
    config()->set('features.defaults.social-login-enabled', true);
    config()->set('services.github.client_id', 'client-id');

    $identity = new SocialiteUser;
    $identity->id = 'gh-1';
    $identity->email = 'social@example.com';
    $identity->name = 'Ada';

    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.com'));
    $provider->shouldReceive('user')->andReturn($identity);
    Socialite::shouldReceive('driver')->with('github')->andReturn($provider);

    $this->get(route('social-auth.update', 'github'));
    $user = User::query()->where('email', 'social@example.com')->firstOrFail();

    expect(acceptedVersions($user))->toEqual(expectedVersions());

    auth()->logout();
    $this->get(route('social-auth.update', 'github'));

    expect(LegalAcceptance::query()->where('user_id', $user->id)->count())->toBe(2);
});

it('creates no user when recording the acceptance fails', function (): void {
    $directory = sys_get_temp_dir().'/legal-'.uniqid();
    File::ensureDirectoryExists($directory);
    config()->set('site.legal_path', $directory);

    $this->withoutExceptionHandling();

    expect(fn () => $this->post(route('register.store'), signupPayload('rollback@example.com')))
        ->toThrow(LogicException::class);

    expect(User::query()->where('email', 'rollback@example.com')->exists())->toBeFalse();

    File::deleteDirectory($directory);
});

it('keeps one row per user, document and version', function (): void {
    $user = User::factory()->create();

    resolve(RecordLegalAcceptance::class)->handle($user);

    expect(fn () => resolve(RecordLegalAcceptance::class)->handle($user))->toThrow(UniqueConstraintViolationException::class);
});

it('belongs to the user who accepted', function (): void {
    $user = User::factory()->create();

    $acceptance = LegalAcceptance::factory()->create(['user_id' => $user->id]);

    expect($acceptance->user->is($user))->toBeTrue();
});

it('keeps the acceptance rows when the account is deleted and removes them when it is purged', function (): void {
    $user = User::factory()->create();
    resolve(RecordLegalAcceptance::class)->handle($user);

    resolve(DeleteAccount::class)->handle($user);

    expect(LegalAcceptance::query()->where('user_id', $user->id)->count())->toBe(2);

    $this->travel(31)->days();
    $this->artisan('gdpr:purge')->assertSuccessful();

    expect(User::withTrashed()->find($user->id))->toBeNull()
        ->and(LegalAcceptance::query()->where('user_id', $user->id)->count())->toBe(0);
});
