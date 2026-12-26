<?php

declare(strict_types=1);

use App\Actions\AssertRegistrationAllowed;
use App\Actions\SeedOrganizationRoles;
use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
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
        'terms' => true,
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
        'terms' => true,
        ...$link,
    ]);
}

/**
 * Registers the way an invitation mail's link does: the raw token rides along
 * as a hidden field.
 */
function registerWithInvitation(string $email, string $token)
{
    return test()->post(route('register.store'), [
        '_friction' => frictionToken(),
        'name' => 'Test User',
        'email' => $email,
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
        'terms' => true,
        'invitation' => $token,
    ]);
}

function inviteWithToken(string $email, string $token = 'raw-invitation-token', string $state = ''): OrganizationInvitation
{
    $factory = OrganizationInvitation::factory();

    if ($state !== '') {
        $factory = $factory->{$state}();
    }

    $invitation = $factory->create(['email' => $email, 'token' => hash('sha256', $token)]);

    // Accepting names a role, and an organization without it refuses the invitation.
    resolve(SeedOrganizationRoles::class)->handle($invitation->organization);

    return $invitation;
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

it('refuses an invited address that carries no token in invite-only mode', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('invited@example.com');

    registerAs('invited@example.com')->assertForbidden();

    expect(User::query()->where('email', 'invited@example.com')->exists())->toBeFalse();
});

it('registers an invitee who carries the token and puts them in the organization', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    $invitation = inviteWithToken('invited@example.com');

    registerWithInvitation('invited@example.com', 'raw-invitation-token')->assertRedirectToRoute('dashboard');

    $user = User::query()->where('email', 'invited@example.com')->firstOrFail();
    expect(OrganizationMembership::query()->where('organization_id', $invitation->organization_id)->where('user_id', $user->id)->exists())->toBeTrue()
        ->and($invitation->refresh()->accepted_at)->not->toBeNull();
});

it('lower-cases a mixed-case address before it matches the invitation', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('mixed@example.com');

    // The form's lowercase rule rejects capitals, so the action is called directly.
    expect(fn () => resolve(AssertRegistrationAllowed::class)->handle('Mixed@Example.com', invitationToken: 'raw-invitation-token'))->not->toThrow(Throwable::class);
});

it('refuses a valid token submitted with a different email', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('invited@example.com');

    registerWithInvitation('squatter@example.com', 'raw-invitation-token')->assertForbidden();

    expect(User::query()->where('email', 'squatter@example.com')->exists())->toBeFalse();
});

it('refuses a token that belongs to another address and a token nobody issued', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('one@example.com', 'token-one');
    inviteWithToken('two@example.com', 'token-two');

    registerWithInvitation('one@example.com', 'token-two')->assertForbidden();
    registerWithInvitation('two@example.com', 'forged')->assertForbidden();
});

it('refuses an expired, accepted or revoked invitation token', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('late@example.com', 'late-token', 'expired');
    inviteWithToken('used@example.com', 'used-token', 'accepted');
    inviteWithToken('gone@example.com', 'gone-token')->delete();

    registerWithInvitation('late@example.com', 'late-token')->assertForbidden();
    registerWithInvitation('used@example.com', 'used-token')->assertForbidden();
    registerWithInvitation('gone@example.com', 'gone-token')->assertForbidden();

    expect(User::query()->whereIn('email', ['late@example.com', 'used@example.com', 'gone@example.com'])->exists())->toBeFalse();
});

it('says the same thing for an invited address as for an unknown one', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('invited@example.com');

    $invited = registerAs('invited@example.com');
    $unknown = registerAs('unknown@example.com');

    expect($invited->inertiaProps('message'))->toBe($unknown->inertiaProps('message'));
});

it('hands a pending invitation token and its email to the register form', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('invited@example.com');

    $this->get(route('register', ['invitation' => 'raw-invitation-token']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('email', 'invited@example.com')
            ->where('invitation', 'raw-invitation-token'));

    $this->get(route('register', ['invitation' => 'forged']))
        ->assertInertia(fn ($page) => $page->where('email', '')->where('invitation', ''));
});

it('offers an invitee without an account a link to register with the token', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('invited@example.com');
    inviteWithToken('member@example.com', 'member-token');
    User::factory()->create(['email' => 'member@example.com']);

    $this->get(route('organization-invitation-acceptance.show', 'raw-invitation-token'))
        ->assertInertia(fn ($page) => $page->where('hasAccount', false));
    $this->get(route('organization-invitation-acceptance.show', 'member-token'))
        ->assertInertia(fn ($page) => $page->where('hasAccount', true));
});

it('ignores an invitation token in open mode but still joins the organization', function (): void {
    $invitation = inviteWithToken('invited@example.com');

    registerAs('plain@example.com')->assertRedirectToRoute('dashboard');
    auth()->logout();
    registerWithInvitation('invited@example.com', 'raw-invitation-token')->assertRedirectToRoute('dashboard');

    expect($invitation->refresh()->accepted_at)->not->toBeNull();
});

it('does not let an invitation admit anyone in waitlist mode', function (): void {
    setSignupMode(SignupMode::Waitlist);
    inviteWithToken('invited@example.com');

    registerAs('invited@example.com')->assertForbidden();
    registerWithInvitation('invited@example.com', 'raw-invitation-token')->assertForbidden();

    expect(User::query()->where('email', 'invited@example.com')->exists())->toBeFalse();
});

it('admits a provider-verified social sign-in that holds a pending invitation in invite-only mode', function (): void {
    setSignupMode(SignupMode::InviteOnly);
    inviteWithToken('social@example.com');
    signUpWithGithub('social@example.com');

    $this->get(route('social-auth.update', 'github'))->assertRedirect(route('dashboard', absolute: false));

    expect(User::query()->where('email', 'social@example.com')->exists())->toBeTrue();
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
