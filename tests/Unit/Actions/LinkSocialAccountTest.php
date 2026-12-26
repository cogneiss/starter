<?php

declare(strict_types=1);

use App\Actions\LinkSocialAccount;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Socialite\Two\User as SocialiteUser;

function identity(string $id = 'provider-1', string $email = 'ada@example.com', ?string $name = 'Ada Lovelace'): SocialiteUser
{
    $identity = new SocialiteUser;
    $identity->id = $id;
    $identity->email = $email;
    $identity->name = $name;

    return $identity;
}

it('creates a verified user and a personal organization for a new identity', function (): void {
    $user = resolve(LinkSocialAccount::class)->handle('github', identity());

    expect($user->email)->toBe('ada@example.com')
        ->and($user->name)->toBe('Ada Lovelace')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->organizations()->count())->toBe(1)
        ->and(SocialAccount::query()->count())->toBe(1);
});

it('falls back to the email when the provider has no name', function (): void {
    $user = resolve(LinkSocialAccount::class)->handle('github', identity(name: null));

    expect($user->name)->toBe('ada@example.com');
});

it('links a provider identity to an existing verified user', function (): void {
    $existing = User::factory()->create(['email' => 'ada@example.com']);

    $user = resolve(LinkSocialAccount::class)->handle('github', identity());

    expect($user->id)->toBe($existing->id)
        ->and(SocialAccount::query()->where('user_id', $existing->id)->count())->toBe(1);
});

it('refuses to link a provider identity to an unverified user', function (): void {
    User::factory()->unverified()->create(['email' => 'ada@example.com']);

    expect(fn () => resolve(LinkSocialAccount::class)->handle('github', identity()))
        ->toThrow(AuthorizationException::class);

    expect(SocialAccount::query()->count())->toBe(0);
});

it('refuses a new identity from a provider it has no verification rule for', function (): void {
    expect(fn () => resolve(LinkSocialAccount::class)->handle('gitlab', identity()))
        ->toThrow(AuthorizationException::class);

    expect(User::query()->exists())->toBeFalse();
});

it('is idempotent for an identity that is already linked', function (): void {
    $existing = User::factory()->create();
    SocialAccount::factory()->create([
        'user_id' => $existing->id,
        'provider' => 'github',
        'provider_user_id' => 'provider-1',
    ]);

    $user = resolve(LinkSocialAccount::class)->handle('github', identity());

    expect($user->id)->toBe($existing->id)
        ->and(SocialAccount::query()->count())->toBe(1);
});

it('links an identity in mixed case to the verified account with that address', function (): void {
    $existing = User::factory()->create(['email' => 'ada@example.com']);

    $user = resolve(LinkSocialAccount::class)->handle('github', identity(email: 'Ada@Example.COM'));

    expect($user->id)->toBe($existing->id)
        ->and(User::query()->count())->toBe(1)
        ->and(SocialAccount::query()->where('user_id', $existing->id)->count())->toBe(1);
})->group('email-case');

it('refuses an identity in mixed case that matches an unverified account', function (): void {
    User::factory()->unverified()->create(['email' => 'ada@example.com']);

    expect(fn () => resolve(LinkSocialAccount::class)->handle('github', identity(email: 'Ada@Example.COM')))
        ->toThrow(AuthorizationException::class);

    expect(SocialAccount::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1);
})->group('email-case');

function microsoftIdentity(mixed $verified, string $email = 'ada@example.com'): SocialiteUser
{
    return identity('tenant-1:object-1', $email)->setRaw(['xms_edov' => $verified]);
}

it('creates a user for a microsoft identity whose email domain is verified', function (mixed $verified): void {
    $user = resolve(LinkSocialAccount::class)->handle('microsoft', microsoftIdentity($verified));

    expect($user->email)->toBe('ada@example.com')
        ->and(SocialAccount::query()->where('provider', 'microsoft')->where('provider_user_id', 'tenant-1:object-1')->count())->toBe(1);
})->with([true, 1, '1', 'true']);

it('links a verified microsoft identity to an existing verified user', function (): void {
    $existing = User::factory()->create(['email' => 'ada@example.com']);

    $user = resolve(LinkSocialAccount::class)->handle('microsoft', microsoftIdentity(true));

    expect($user->id)->toBe($existing->id);
});

it('refuses a new microsoft identity unless xms_edov is true', function (mixed $verified): void {
    $victim = User::factory()->create(['email' => 'ada@example.com']);

    expect(fn () => resolve(LinkSocialAccount::class)->handle('microsoft', microsoftIdentity($verified)))
        ->toThrow(AuthorizationException::class);

    expect(SocialAccount::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1)
        ->and(SocialAccount::query()->where('user_id', $victim->id)->exists())->toBeFalse();
})->with([[null], [false], [0], ['0'], ['false'], ['yes'], [2], [[]]]);

it('refuses a microsoft identity with no xms_edov key at all', function (): void {
    expect(fn () => resolve(LinkSocialAccount::class)->handle('microsoft', identity('tenant-1:object-1')))
        ->toThrow(AuthorizationException::class);

    expect(User::query()->exists())->toBeFalse();
});

it('refuses a verified microsoft identity that has no email', function (): void {
    expect(fn () => resolve(LinkSocialAccount::class)->handle('microsoft', microsoftIdentity(true, '')))
        ->toThrow(AuthorizationException::class);
});

it('refuses to link a verified microsoft identity to an unverified user', function (): void {
    User::factory()->unverified()->create(['email' => 'ada@example.com']);

    expect(fn () => resolve(LinkSocialAccount::class)->handle('microsoft', microsoftIdentity(true)))
        ->toThrow(AuthorizationException::class);
});

it('signs a linked microsoft identity in without an email claim', function (): void {
    $existing = User::factory()->create();
    SocialAccount::factory()->create([
        'user_id' => $existing->id,
        'provider' => 'microsoft',
        'provider_user_id' => 'tenant-1:object-1',
    ]);

    $user = resolve(LinkSocialAccount::class)->handle('microsoft', identity('tenant-1:object-1', '')->setRaw([]));

    expect($user->id)->toBe($existing->id);
});

it('keeps the same object id in another tenant apart', function (): void {
    $existing = User::factory()->create();
    SocialAccount::factory()->create([
        'user_id' => $existing->id,
        'provider' => 'microsoft',
        'provider_user_id' => 'tenant-1:object-1',
    ]);

    $other = microsoftIdentity(true, 'grace@example.com');
    $other->id = 'tenant-2:object-1';

    $user = resolve(LinkSocialAccount::class)->handle('microsoft', $other);

    expect($user->id)->not->toBe($existing->id);
});

it('never links a personal microsoft account to an existing user by email', function (): void {
    $victim = User::factory()->create(['email' => 'ada@example.com']);
    $personal = identity('9188040d-6c67-4c5b-b112-36a304b66dad:object-1', 'ada@example.com')
        ->setRaw(['xms_edov' => true, 'tid' => '9188040D-6C67-4C5B-B112-36A304B66DAD']);

    expect(fn () => resolve(LinkSocialAccount::class)->handle('microsoft', $personal))
        ->toThrow(AuthorizationException::class);

    expect(SocialAccount::query()->exists())->toBeFalse()
        ->and(User::query()->sole()->is($victim))->toBeTrue();
});

it('still creates an account for a personal microsoft identity with a new address', function (): void {
    $personal = identity('9188040d-6c67-4c5b-b112-36a304b66dad:object-1', 'new@example.com')
        ->setRaw(['xms_edov' => true, 'tid' => '9188040d-6c67-4c5b-b112-36a304b66dad']);

    $user = resolve(LinkSocialAccount::class)->handle('microsoft', $personal);

    expect($user->email)->toBe('new@example.com');
});

it('signs a returning personal microsoft identity in on its tenant and object id', function (): void {
    $existing = User::factory()->create();
    SocialAccount::factory()->create([
        'user_id' => $existing->id,
        'provider' => 'microsoft',
        'provider_user_id' => '9188040d-6c67-4c5b-b112-36a304b66dad:object-1',
    ]);
    $personal = identity('9188040d-6c67-4c5b-b112-36a304b66dad:object-1', $existing->email)
        ->setRaw(['xms_edov' => true, 'tid' => '9188040d-6c67-4c5b-b112-36a304b66dad']);

    expect(resolve(LinkSocialAccount::class)->handle('microsoft', $personal)->is($existing))->toBeTrue();
});
