<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

beforeEach(function (): void {
    config([
        'security.password_uncompromised' => true,
        'security.password_uncompromised_threshold' => 0,
    ]);
});

function fakeHibp(string $password, int $count): void
{
    $hash = mb_strtoupper(sha1($password));

    Http::fake([
        'api.pwnedpasswords.com/range/*' => Http::response(mb_substr($hash, 5).':'.$count."\r\n".'0000000000000000000000000000000000A:1', 200),
    ]);
}

it('refuses a breached password on registration', function (): void {
    fakeHibp('password1234', 9000);

    $this->fromRoute('register')
        ->post(route('register.store'), [
            '_friction' => frictionToken(),
            'name' => 'Test User',
            'email' => 'breach@example.com',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
        ])
        ->assertSessionHasErrors('password');

    expect(User::query()->where('email', 'breach@example.com')->exists())->toBeFalse();
});

it('accepts a password that is not in the breach list', function (): void {
    Http::fake(['api.pwnedpasswords.com/range/*' => Http::response('0000000000000000000000000000000000A:1', 200)]);

    expect(Validator::make(['password' => 'tr0ub4dor&3-horse'], ['password' => Password::defaults()])->passes())->toBeTrue();
});

it('sends only the five character hash prefix', function (): void {
    Http::fake(['api.pwnedpasswords.com/range/*' => Http::response('', 200)]);

    Validator::make(['password' => 'tr0ub4dor&3-horse'], ['password' => Password::defaults()])->passes();

    $prefix = mb_substr(mb_strtoupper(sha1('tr0ub4dor&3-horse')), 0, 5);

    Http::assertSent(fn ($request): bool => str_ends_with((string) $request->url(), '/range/'.$prefix));
});

it('refuses a breached password on password update', function (): void {
    fakeHibp('password1234', 5);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->fromRoute('password.edit')
        ->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
        ])
        ->assertSessionHasErrors('password');
});

it('skips the breach check when switched off', function (): void {
    config(['security.password_uncompromised' => false]);
    Http::fake();

    expect(Validator::make(['password' => 'password1234'], ['password' => Password::defaults()])->passes())->toBeTrue();

    Http::assertNothingSent();
});

it('passes when the breach API is unreachable', function (): void {
    Http::fake(['api.pwnedpasswords.com/range/*' => Http::response('', 500)]);

    expect(Validator::make(['password' => 'password1234'], ['password' => Password::defaults()])->passes())->toBeTrue();
});

it('keeps the minimum length of eight', function (): void {
    Http::fake();

    expect(Validator::make(['password' => 'short'], ['password' => Password::defaults()])->passes())->toBeFalse();
});
