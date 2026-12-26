<?php

declare(strict_types=1);

use App\Actions\AddOrganizationMember;
use App\Actions\CreateUser;
use App\Actions\LinkSocialAccount;
use App\Actions\UpdateTwoFactorPolicy;
use App\Models\Activity;
use App\Models\ImpersonationLog;
use App\Models\OnboardingProgress;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\TwoFactorPolicy;
use Illuminate\Support\Facades\Password;
use Laravel\Socialite\Two\User as SocialiteUser;
use PragmaRX\Google2FA\Google2FA;

function organizationWithTwoFactorRole(int $graceDays, string $roleName = 'Member'): Organization
{
    $organization = Organization::factory()->create(['two_factor_grace_days' => $graceDays]);
    User::factory()->forOrganization($organization)->create();

    Role::query()->where('organization_id', $organization->id)->where('name', $roleName)->update(['requires_two_factor' => true]);

    return $organization;
}

function actingAsFresh(mixed $test, User $user): mixed
{
    auth()->forgetGuards();

    return $test->actingAs($user);
}

function signUpPerson(string $email = 'ada@example.com'): User
{
    $person = resolve(CreateUser::class)->handle(['name' => 'Ada', 'email' => $email], 'correct-horse-9!', emailVerified: true)->refresh();
    $person->markEmailAsVerified();

    return $person;
}

function joinAs(User $person, Organization $organization, string $roleName = 'Member'): void
{
    resolve(AddOrganizationMember::class)->handle($organization, $person, $roleName);

    OnboardingProgress::factory()->skipped()->create(['organization_id' => $organization->id, 'user_id' => $person->id]);

    $person->forceFill(['current_organization_id' => $organization->id])->save();
}

function confirmTwoFactor(mixed $test, User $person): void
{
    $test->actingAs($person)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.enable'))->assertRedirect();

    $secret = decrypt($person->refresh()->two_factor_secret);

    $test->actingAs($person)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.confirm'), ['code' => resolve(Google2FA::class)->getCurrentOtp($secret)])
        ->assertRedirect();
}

it('does not hold a person in a role that needs nothing', function (): void {
    $organization = organizationWithTwoFactorRole(0);
    $free = signUpPerson();
    joinAs($free, $organization, 'Admin');

    actingAsFresh($this, $free)->get(route('dashboard'))->assertOk();
});

it('holds a person with a required role at once when grace is 0', function (): void {
    $organization = organizationWithTwoFactorRole(0);
    $held = signUpPerson();
    joinAs($held, $organization);

    actingAsFresh($this, $held)->get(route('dashboard'))->assertRedirectToRoute('two-factor.show');

    expect(OrganizationMembership::query()->where('user_id', $held->id)->value('two_factor_grace_ends_at'))->toBeNull();
});

it('lets a person work during grace, starts the clock once and holds them after it', function (): void {
    $organization = organizationWithTwoFactorRole(7);
    $person = signUpPerson();
    joinAs($person, $organization);

    actingAsFresh($this, $person)->get(route('dashboard'))->assertOk();

    $first = OrganizationMembership::query()->where('user_id', $person->id)->where('organization_id', $organization->id)->value('two_factor_grace_ends_at');
    expect($first)->not->toBeNull();

    $this->travel(2)->days();
    actingAsFresh($this, $person)->get(route('dashboard'))->assertOk();

    expect(OrganizationMembership::query()->where('user_id', $person->id)->where('organization_id', $organization->id)->value('two_factor_grace_ends_at'))
        ->toEqual($first);

    $this->travel(6)->days();
    actingAsFresh($this, $person)->get(route('dashboard'))->assertRedirectToRoute('two-factor.show');
});

it('lets a held person set up two-factor through the Fortify routes and reach the dashboard', function (): void {
    $organization = organizationWithTwoFactorRole(0);
    $person = signUpPerson();
    joinAs($person, $organization);

    actingAsFresh($this, $person)->get(route('dashboard'))->assertRedirectToRoute('two-factor.show');
    actingAsFresh($this, $person)->get(route('password.confirm'))->assertOk();
    actingAsFresh($this, $person)->withSession(['auth.password_confirmed_at' => time()])->get(route('two-factor.show'))->assertOk();

    confirmTwoFactor($this, $person);

    actingAsFresh($this, $person->refresh())->get(route('dashboard'))->assertOk();
});

it('lets an unverified signup reach the verification notice without a loop', function (): void {
    $organization = organizationWithTwoFactorRole(0);
    $person = resolve(CreateUser::class)->handle(['name' => 'Bo', 'email' => 'bo@example.com'], 'correct-horse-9!')->refresh();
    joinAs($person, $organization);

    actingAsFresh($this, $person)->get(route('verification.notice'))->assertOk();
    actingAsFresh($this, $person)->get(route('dashboard'))->assertRedirectToRoute('verification.notice');
});

it('lets a social signup set a password through the reset flow and finish setup', function (): void {
    $organization = organizationWithTwoFactorRole(0);

    $identity = new SocialiteUser;
    $identity->id = 'provider-9';
    $identity->email = 'social@example.com';
    $identity->name = 'Soc Ial';
    $identity->user = ['email_verified' => true];

    $person = resolve(LinkSocialAccount::class)->handle('github', $identity)->refresh();
    $person->markEmailAsVerified();
    joinAs($person, $organization);

    $this->post(route('password.update'), [
        'token' => Password::broker()->createToken($person),
        'email' => $person->email,
        'password' => 'brand-new-password-9!',
        'password_confirmation' => 'brand-new-password-9!',
    ])->assertSessionHasNoErrors();

    actingAsFresh($this, $person->refresh())->get(route('dashboard'))->assertRedirectToRoute('two-factor.show');

    confirmTwoFactor($this, $person);

    actingAsFresh($this, $person->refresh())->get(route('dashboard'))->assertOk();
});

it('does not hold a person in their personal organization, and keeps the switch working', function (): void {
    $organization = organizationWithTwoFactorRole(0);
    $person = signUpPerson();
    $personal = $person->currentOrganization;
    OnboardingProgress::factory()->skipped()->create(['organization_id' => $personal->id, 'user_id' => $person->id]);
    joinAs($person, $organization);

    actingAsFresh($this, $person)->put(route('organization-switch.update'), ['organization' => $personal->id])->assertRedirect();
    expect($person->refresh()->current_organization_id)->toBe($personal->id);

    actingAsFresh($this, $person)->get(route('dashboard'))->assertOk();
});

it('lets a held person leave the organization that holds them', function (): void {
    $organization = organizationWithTwoFactorRole(0);
    $person = signUpPerson();
    joinAs($person, $organization);

    actingAsFresh($this, $person)->post(route('organization-leave.store'), ['password' => 'correct-horse-9!'])
        ->assertRedirectToRoute('dashboard')
        ->assertSessionHasNoErrors();

    expect(OrganizationMembership::query()->where('user_id', $person->id)->where('organization_id', $organization->id)->exists())->toBeFalse();
});

it('keeps the clocks of two organizations independent', function (): void {
    $first = organizationWithTwoFactorRole(7);
    $second = organizationWithTwoFactorRole(30);
    $person = signUpPerson();
    joinAs($person, $first);
    joinAs($person, $second);

    actingAsFresh($this, $person)->get(route('dashboard'))->assertOk();
    $this->travel(1)->days();
    $person->forceFill(['current_organization_id' => $first->id])->save();
    actingAsFresh($this, $person)->get(route('dashboard'))->assertOk();

    $ends = fn (Organization $organization) => OrganizationMembership::query()
        ->where('user_id', $person->id)->where('organization_id', $organization->id)->value('two_factor_grace_ends_at');

    expect($ends($first))->not->toEqual($ends($second));
});

it('exempts impersonation and leaves API tokens alone', function (): void {
    $organization = organizationWithTwoFactorRole(0);
    $person = signUpPerson();
    joinAs($person, $organization);
    $admin = User::factory()->superAdmin()->create();
    $log = ImpersonationLog::factory()->create(['impersonator_user_id' => $admin->id, 'impersonated_user_id' => $person->id]);

    actingAsFresh($this, $person)
        ->withSession([Impersonation::USER_KEY => $admin->id, Impersonation::LOG_KEY => $log->id])
        ->get(route('dashboard'))
        ->assertOk();

    [, $bearer] = apiBearer($organization, ['read:users'], $person);
    auth()->forgetGuards();
    $this->flushSession();
    $this->withHeader('Authorization', $bearer)->getJson('/api/v1/users')->assertOk();
});

it('saves the policy for the organization and writes one audit row', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $member = Role::query()->where('organization_id', $organization->id)->where('name', 'Member')->firstOrFail();

    actingAsFresh($this, $owner)
        ->patch(route('organization-two-factor-policy.update'), ['role_ids' => [$member->id], 'grace_days' => 14])
        ->assertRedirectToRoute('organization-security.edit');

    expect($member->refresh()->requires_two_factor)->toBeTrue()
        ->and($organization->refresh()->two_factor_grace_days)->toBe(14)
        ->and(Activity::query()->where('event', 'security_updated')->where('organization_id', $organization->id)->count())->toBe(1);

    actingAsFresh($this, $owner)
        ->patch(route('organization-two-factor-policy.update'), ['role_ids' => [], 'grace_days' => 0])
        ->assertRedirect();

    expect($member->refresh()->requires_two_factor)->toBeFalse();

    actingAsFresh($this, $owner)->get(route('organization-security.edit'))
        ->assertInertia(fn ($page) => $page->where('security.two_factor_grace_days', 0)->has('security.two_factor_roles'));
});

it('refuses a foreign role id and 91 days', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $other = Organization::factory()->create();
    User::factory()->forOrganization($other)->create();
    $foreign = Role::query()->where('organization_id', $other->id)->firstOrFail();
    $own = Role::query()->where('organization_id', $organization->id)->firstOrFail();

    actingAsFresh($this, $owner)->patch(route('organization-two-factor-policy.update'), ['role_ids' => [$foreign->id], 'grace_days' => 1])
        ->assertSessionHasErrors('role_ids.0');
    actingAsFresh($this, $owner)->patch(route('organization-two-factor-policy.update'), ['role_ids' => [], 'grace_days' => 91])
        ->assertSessionHasErrors('grace_days');

    expect(Activity::query()->where('event', 'security_updated')->count())->toBe(0);
});

it('refuses a member without update permission', function (): void {
    $organization = Organization::factory()->create();
    User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();
    $own = Role::query()->where('organization_id', $organization->id)->firstOrFail();

    actingAsFresh($this, $member)->patch(route('organization-two-factor-policy.update'), ['role_ids' => [$own->id], 'grace_days' => 1])
        ->assertForbidden();
});

it('shares no deadline without a requirement', function (): void {
    $plain = Organization::factory()->create(['two_factor_grace_days' => 7]);
    $plainUser = User::factory()->forOrganization($plain)->withoutTwoFactor()->create();
    actingAsFresh($this, $plainUser)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('twoFactorDeadline', null));
});

it('shares a deadline only while a grace period runs', function (): void {
    $organization = organizationWithTwoFactorRole(7);
    $person = signUpPerson();
    joinAs($person, $organization);

    actingAsFresh($this, $person)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('twoFactorDeadline', fn ($value): bool => is_string($value)));

    $person->forceFill(['two_factor_secret' => encrypt('SECRET'), 'two_factor_confirmed_at' => now()])->save();
    actingAsFresh($this, $person->refresh())->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('twoFactorDeadline', null));

    $zero = organizationWithTwoFactorRole(0);
    $held = signUpPerson('zero@example.com');
    joinAs($held, $zero);
    expect(resolve(TwoFactorPolicy::class)->deadline($held, $zero))->toBeNull();

    resolve(TwoFactorPolicy::class)->startGrace($held, $zero);
    expect(OrganizationMembership::query()->where('user_id', $held->id)->where('organization_id', $zero->id)->value('two_factor_grace_ends_at'))->toBeNull();
});

it('applies the organization-wide switch with the same grace days', function (): void {
    $organization = Organization::factory()->create(['require_two_factor' => true, 'two_factor_grace_days' => 3]);
    $user = User::factory()->forOrganization($organization)->withoutTwoFactor()->create();

    actingAsFresh($this, $user)->get(route('dashboard'))->assertOk();
    $this->travel(4)->days();
    actingAsFresh($this, $user)->get(route('dashboard'))->assertRedirectToRoute('two-factor.show');
});

it('does not renew the grace clock when a held person leaves and rejoins', function (): void {
    $organization = organizationWithTwoFactorRole(7);
    $person = signUpPerson();
    joinAs($person, $organization);

    actingAsFresh($this, $person)->get(route('dashboard'))->assertOk();
    $first = OrganizationMembership::query()->where('user_id', $person->id)->where('organization_id', $organization->id)->value('two_factor_grace_ends_at');

    $this->travel(5)->days();
    actingAsFresh($this, $person)->post(route('organization-leave.store'), ['password' => 'correct-horse-9!'])->assertRedirect();
    resolve(AddOrganizationMember::class)->handle($organization, $person, 'Member');
    $person->forceFill(['current_organization_id' => $organization->id])->save();

    actingAsFresh($this, $person)->get(route('dashboard'))->assertOk();
    expect(OrganizationMembership::query()->where('user_id', $person->id)->where('organization_id', $organization->id)->value('two_factor_grace_ends_at'))->toEqual($first);

    $this->travel(3)->days();
    actingAsFresh($this, $person)->get(route('dashboard'))->assertRedirectToRoute('two-factor.show');
});

it('caps a running clock when the grace period is shortened', function (): void {
    $organization = organizationWithTwoFactorRole(30);
    $person = signUpPerson();
    joinAs($person, $organization);

    actingAsFresh($this, $person)->get(route('dashboard'))->assertOk();

    resolve(UpdateTwoFactorPolicy::class)->handle($organization, [], 1);

    expect(OrganizationMembership::query()->where('user_id', $person->id)->where('organization_id', $organization->id)->value('two_factor_grace_ends_at'))
        ->toBeLessThanOrEqual(now()->addDay()->addSecond());
});

it('lets a held person delete the account and request a personal-data export', function (): void {
    $organization = organizationWithTwoFactorRole(0);
    $person = signUpPerson();
    joinAs($person, $organization);

    $export = actingAsFresh($this, $person)->post(route('gdpr-export.store'))->assertRedirect();
    expect($export->headers->get('Location'))->not->toContain('two-factor');

    actingAsFresh($this, $person)->delete(route('user.destroy'), ['password' => 'correct-horse-9!'])->assertRedirect('/');

    expect(User::query()->whereKey($person->id)->exists())->toBeFalse();
});
