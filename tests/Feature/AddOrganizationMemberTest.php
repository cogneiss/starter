<?php

declare(strict_types=1);

use App\Actions\AddOrganizationMember;
use App\Actions\CreateOrganizationInvitation;
use App\Actions\ReactivateOrganizationMembership;
use App\Actions\SeedOrganizationRoles;
use App\Contracts\NullSeatSync;
use App\Contracts\SeatGuard;
use App\Contracts\SeatSync;
use App\Contracts\UnlimitedSeatGuard;
use App\Enums\MembershipStatus;
use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Jobs\RecountOrganizationSeats;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\PlatformSettings;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

function fullGuard(): void
{
    app()->instance(SeatGuard::class, new class implements SeatGuard
    {
        public function assertCanAdd(Organization $organization, int $adding = 1): void
        {
            throw ValidationException::withMessages(['seats' => 'full']);
        }

        public function usage(Organization $organization): null
        {
            return null;
        }
    });
}

function modeRegister(string $email, string $token = ''): TestResponse
{
    return test()->post(route('register.store'), [
        '_friction' => frictionToken(),
        'name' => 'Test User',
        'email' => $email,
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
        'terms' => true,
        ...($token === '' ? [] : ['invitation' => $token]),
    ]);
}

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    resolve(SeedOrganizationRoles::class)->handle($this->organization);
});

it('binds the permissive defaults', function (): void {
    expect(resolve(SeatGuard::class))->toBeInstanceOf(UnlimitedSeatGuard::class)
        ->and(resolve(SeatSync::class))->toBeInstanceOf(NullSeatSync::class);

    resolve(SeatGuard::class)->assertCanAdd($this->organization, 5);
    resolve(SeatSync::class)->sync($this->organization);
});

it('adds an existing account with the role and sets the current organization', function (): void {
    Queue::fake();
    $user = User::factory()->create(['current_organization_id' => null]);

    $membership = resolve(AddOrganizationMember::class)->handle($this->organization, $user, 'Member');

    expect($membership->status)->toBe(MembershipStatus::Active)
        ->and($user->refresh()->current_organization_id)->toBe($this->organization->id)
        ->and(resolve(OrganizationContext::class)->runAs($this->organization, fn (): bool => $user->hasRole('Member')))->toBeTrue();

    Queue::assertPushed(RecountOrganizationSeats::class, 1);
});

it('is idempotent and keeps the current organization it already has', function (): void {
    Queue::fake();
    $user = User::factory()->forOrganization(Organization::factory()->create())->create();
    $current = $user->current_organization_id;

    $first = resolve(AddOrganizationMember::class)->handle($this->organization, $user, 'Member');
    $second = resolve(AddOrganizationMember::class)->handle($this->organization, $user, 'Member');

    expect($second->id)->toBe($first->id)
        ->and(OrganizationMembership::query()->where('organization_id', $this->organization->id)->where('user_id', $user->id)->count())->toBe(1)
        ->and($user->refresh()->current_organization_id)->toBe($current);

    Queue::assertPushed(RecountOrganizationSeats::class, 1);
});

it('refuses a role the organization does not have and writes nothing', function (): void {
    Queue::fake();
    $user = User::factory()->create();

    expect(fn () => resolve(AddOrganizationMember::class)->handle($this->organization, $user, 'Nonexistent'))
        ->toThrow(ValidationException::class);

    expect(OrganizationMembership::query()->where('user_id', $user->id)->exists())->toBeFalse();
    Queue::assertNotPushed(RecountOrganizationSeats::class);
});

it('refuses an account that was never saved', function (): void {
    expect(fn () => resolve(AddOrganizationMember::class)->handle($this->organization, User::factory()->make(), 'Member'))
        ->toThrow(InvalidArgumentException::class);
});

it('consults the seat guard and writes no row when it refuses', function (): void {
    Queue::fake();
    fullGuard();
    $user = User::factory()->create();

    expect(fn () => resolve(AddOrganizationMember::class)->handle($this->organization, $user, 'Member'))
        ->toThrow(ValidationException::class);

    expect(OrganizationMembership::query()->where('user_id', $user->id)->exists())->toBeFalse();
    Queue::assertNothingPushed();
});

it('consults the seat guard when reactivating and when inviting', function (): void {
    Queue::fake();
    $owner = User::factory()->forOrganization($this->organization)->create();
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();
    $membership = $this->organization->memberships()->where('user_id', $member->id)->sole();
    $membership->forceFill(['status' => MembershipStatus::Suspended])->save();

    fullGuard();

    expect(fn () => resolve(ReactivateOrganizationMembership::class)->handle($membership))->toThrow(ValidationException::class)
        ->and($membership->refresh()->status)->toBe(MembershipStatus::Suspended);

    expect(fn () => resolve(OrganizationContext::class)->runAs(
        $this->organization,
        fn () => resolve(CreateOrganizationInvitation::class)->handle($this->organization, $owner, 'new@example.com', 'Member'),
    ))->toThrow(ValidationException::class);

    expect(OrganizationInvitation::query()->withoutGlobalScopes()->where('email', 'new@example.com')->exists())->toBeFalse();
});

describe('signup modes', function (): void {
    it('refuses a new account that has no admission proof', function (SignupMode $mode, int $status): void {
        resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, $mode->value);

        modeRegister('stranger@example.com');

        expect(User::query()->where('email', 'stranger@example.com')->exists())->toBe($status === 200);
    })->with([
        'open' => [SignupMode::Open, 200],
        'invite_only' => [SignupMode::InviteOnly, 403],
        'waitlist' => [SignupMode::Waitlist, 403],
    ]);

    it('adds an existing account through the chokepoint in every mode', function (SignupMode $mode): void {
        Queue::fake();
        resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, $mode->value);
        $user = User::factory()->create();

        resolve(AddOrganizationMember::class)->handle($this->organization, $user, 'Member');

        expect(OrganizationMembership::query()->where('organization_id', $this->organization->id)->where('user_id', $user->id)->exists())->toBeTrue();
    })->with(SignupMode::cases());

    it('registers an invitee with a token and joins through the chokepoint in invite_only', function (): void {
        resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, SignupMode::InviteOnly->value);
        OrganizationInvitation::factory()->create([
            'organization_id' => $this->organization->id,
            'email' => 'invited@example.com',
            'token' => hash('sha256', 'raw-token'),
        ]);

        modeRegister('invited@example.com', 'raw-token')->assertRedirectToRoute('dashboard');

        $user = User::query()->where('email', 'invited@example.com')->firstOrFail();
        expect(OrganizationMembership::query()->where('organization_id', $this->organization->id)->where('user_id', $user->id)->exists())->toBeTrue();
    });

    it('still refuses a waitlist registration that rides on an invitation', function (): void {
        resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, SignupMode::Waitlist->value);
        OrganizationInvitation::factory()->create([
            'organization_id' => $this->organization->id,
            'email' => 'invited@example.com',
            'token' => hash('sha256', 'raw-token'),
        ]);

        modeRegister('invited@example.com', 'raw-token')->assertForbidden();

        expect(User::query()->where('email', 'invited@example.com')->exists())->toBeFalse();
    });

    it('rolls the new account back when the organization is full', function (): void {
        OrganizationInvitation::factory()->create([
            'organization_id' => $this->organization->id,
            'email' => 'invited@example.com',
            'token' => hash('sha256', 'raw-token'),
        ]);
        fullGuard();

        modeRegister('invited@example.com', 'raw-token')->assertSessionHasErrors('seats');

        expect(User::query()->where('email', 'invited@example.com')->exists())->toBeFalse();
    });
});
