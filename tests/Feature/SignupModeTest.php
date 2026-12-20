<?php

declare(strict_types=1);

use App\Actions\AssertRegistrationAllowed;
use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function setSignupMode(SignupMode $mode): void
{
    resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, $mode->value);
}

function registerAs(string $email)
{
    return test()->post(route('register.store'), [
        '_friction' => frictionToken(),
        'name' => 'Test User',
        'email' => $email,
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
    ]);
}

/**
 * Registers the way the approval mail's link does: the signed query values ride
 * along as hidden fields.
 *
 * @return array{expires: string, signature: string}
 */
function approvalLink(string $signedFor, ?DateTimeInterface $expiresAt = null): array
{
    $url = URL::temporarySignedRoute('register', $expiresAt ?? now()->addDays(7), ['email' => $signedFor]);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return ['expires' => (string) $query['expires'], 'signature' => (string) $query['signature']];
}

function registerWithLink(string $email, array $link)
{
    return test()->post(route('register.store'), [
        '_friction' => frictionToken(),
        'name' => 'Test User',
        'email' => $email,
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
        ...$link,
    ]);
}

function signUpWithGithub(string $email): void
{
    config()->set('features.defaults.social-login-enabled', true);
    config()->set('services.github.client_id', 'client-id');

    $identity = new SocialiteUser;
    $identity->id = 'gh-'.$email;
    $identity->email = $email;
    $identity->name = 'Ada';

    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.com'));
    $provider->shouldReceive('user')->andReturn($identity);
    Socialite::shouldReceive('driver')->with('github')->andReturn($provider);
}

it('lets anyone register in open mode', function (): void {
    registerAs('open@example.com')->assertRedirectToRoute('dashboard');

    expect(User::query()->where('email', 'open@example.com')->exists())->toBeTrue();
});

it('refuses a registration without an invitation in invite-only mode', function (): void {
    setSignupMode(SignupMode::InviteOnly);

    registerAs('nobody@example.com')->assertForbidden();

    expect(User::query()->where('email', 'nobody@example.com')->exists())->toBeFalse();
});

it('admits a pending invitation in invite-only mode whatever the case typed', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    OrganizationInvitation::factory()->create(['email' => 'invited@example.com']);

    registerAs('invited@example.com')->assertRedirectToRoute('dashboard');
    expect(User::query()->where('email', 'invited@example.com')->exists())->toBeTrue();
});

it('lower-cases a mixed-case address before it looks for an invitation', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    OrganizationInvitation::factory()->create(['email' => 'mixed@example.com']);

    // The form's lowercase rule rejects capitals, so the action is called directly.
    expect(fn () => resolve(AssertRegistrationAllowed::class)->handle('Mixed@Example.com'))->not->toThrow(Throwable::class);
});

it('refuses an expired or accepted invitation in invite-only mode', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    OrganizationInvitation::factory()->expired()->create(['email' => 'late@example.com']);
    OrganizationInvitation::factory()->accepted()->create(['email' => 'used@example.com']);

    registerAs('late@example.com')->assertForbidden();
    registerAs('used@example.com')->assertForbidden();
});

it('admits only an approved entry in waitlist mode and removes the entry on registration', function (): void {
    setSignupMode(SignupMode::Waitlist);
    WaitlistEntry::factory()->create(['email' => 'pending@example.com']);
    WaitlistEntry::factory()->rejected()->create(['email' => 'rejected@example.com']);
    WaitlistEntry::factory()->approved()->create(['email' => 'approved@example.com']);

    registerAs('pending@example.com')->assertForbidden();
    registerAs('rejected@example.com')->assertForbidden();
    registerAs('stranger@example.com')->assertForbidden();

    registerAs('approved@example.com')->assertForbidden();

    auth()->logout();
    registerWithLink('approved@example.com', approvalLink('approved@example.com'))->assertRedirectToRoute('dashboard');

    expect(WaitlistEntry::query()->where('email', 'approved@example.com')->exists())->toBeFalse()
        ->and(WaitlistEntry::query()->count())->toBe(2);
});

it('does not let an approved address register without the mailed link, and keeps the entry', function (): void {
    setSignupMode(SignupMode::Waitlist);
    WaitlistEntry::factory()->approved()->create(['email' => 'victim@example.com']);

    $squat = registerAs('victim@example.com');
    $unknown = registerAs('nobody@example.com');

    $squat->assertForbidden();
    expect($squat->inertiaProps('message'))->toBe($unknown->inertiaProps('message'))
        ->and(User::query()->where('email', 'victim@example.com')->exists())->toBeFalse()
        ->and(WaitlistEntry::query()->where('email', 'victim@example.com')->exists())->toBeTrue();
});

it('refuses a link signed for another address or an expired one, like an unknown address', function (): void {
    setSignupMode(SignupMode::Waitlist);
    WaitlistEntry::factory()->approved()->create(['email' => 'victim@example.com']);
    WaitlistEntry::factory()->approved()->create(['email' => 'mine@example.com']);

    registerWithLink('victim@example.com', approvalLink('mine@example.com'))->assertForbidden();
    registerWithLink('victim@example.com', approvalLink('victim@example.com', now()->subMinute()))->assertForbidden();
    registerWithLink('victim@example.com', ['expires' => '9999999999', 'signature' => 'forged'])->assertForbidden();

    expect(User::query()->where('email', 'victim@example.com')->exists())->toBeFalse();
});

it('does not accept a valid link for an address that is not approved', function (): void {
    setSignupMode(SignupMode::Waitlist);
    WaitlistEntry::factory()->create(['email' => 'pending@example.com']);

    registerWithLink('pending@example.com', approvalLink('pending@example.com'))->assertForbidden();
});

it('hands the signed values to the register form so they are posted back', function (): void {
    setSignupMode(SignupMode::Waitlist);
    $link = approvalLink('victim@example.com');

    $this->get(route('register', ['email' => 'victim@example.com', ...$link]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('email', 'victim@example.com')
            ->where('expires', $link['expires'])
            ->where('signature', $link['signature']));
});

it('says the same thing whether or not the address is on a list', function (): void {
    setSignupMode(SignupMode::Waitlist);
    WaitlistEntry::factory()->create(['email' => 'listed@example.com']);

    $listed = registerAs('listed@example.com');
    $unknown = registerAs('unknown@example.com');

    $listed->assertForbidden();
    expect($listed->inertiaProps('message'))->toBe($unknown->inertiaProps('message'));
});

it('applies the mode to a new social sign-in', function (SignupMode $mode): void {
    setSignupMode($mode);
    signUpWithGithub('social@example.com');

    $this->get(route('social-auth.update', 'github'))->assertForbidden();

    expect(User::query()->where('email', 'social@example.com')->exists())->toBeFalse();
})->with([SignupMode::InviteOnly, SignupMode::Waitlist]);

it('admits a social sign-in that holds an approved entry', function (): void {
    setSignupMode(SignupMode::Waitlist);
    WaitlistEntry::factory()->approved()->create(['email' => 'social@example.com']);
    signUpWithGithub('social@example.com');

    $this->get(route('social-auth.update', 'github'))->assertRedirect(route('dashboard', absolute: false));

    expect(User::query()->where('email', 'social@example.com')->exists())->toBeTrue();
});

it('lets an existing user sign in through social login in any mode', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    User::factory()->create(['email' => 'social@example.com']);
    signUpWithGithub('social@example.com');

    $this->get(route('social-auth.update', 'github'))->assertRedirect();

    expect(User::query()->where('email', 'social@example.com')->count())->toBe(1);
});

it('tells the register page which mode is active', function (): void {
    setSignupMode(SignupMode::Waitlist);

    $this->get(route('register'))->assertInertia(fn ($page) => $page->where('signupMode', 'waitlist'));
});
