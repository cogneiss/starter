<?php

declare(strict_types=1);

use App\Actions\AcceptOrganizationInvitation;
use App\Actions\AddOrganizationMember;
use App\Actions\CreateOrganizationInvitation;
use App\Actions\ReactivateOrganizationMembership;
use App\Actions\SeedOrganizationRoles;
use App\Billing\PlanSeatGuard;
use App\Contracts\SeatGuard;
use App\Contracts\UnlimitedSeatGuard;
use App\Enums\MembershipStatus;
use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Exceptions\SeatLimitReached;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Subscription;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\PlatformSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    Notification::fake();
    Cache::flush();
    config([
        'billing.enabled' => true,
        'billing.plans.free.max_seats' => 3,
        'billing.plans.pro.stripe_prices' => ['monthly' => 'price_pro_m', 'yearly' => null],
    ]);

    $this->organization = Organization::factory()->create(['personal' => false]);
    resolve(SeedOrganizationRoles::class)->handle($this->organization);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->guard = resolve(PlanSeatGuard::class);
});

function fillSeats(Organization $organization, int $members): void
{
    User::factory()->count($members)->forOrganization($organization, 'Member')->create();
}

function inviteWithinSeats(Organization $organization, User $by, string $email): OrganizationInvitation
{
    return OrganizationContext::run($organization, fn (): OrganizationInvitation => resolve(CreateOrganizationInvitation::class)->handle($organization, $by, $email, 'Member'));
}

it('binds the plan guard only while billing is enabled', function (): void {
    expect(resolve(SeatGuard::class))->toBeInstanceOf(PlanSeatGuard::class);

    config(['billing.enabled' => false]);

    expect(resolve(SeatGuard::class))->toBeInstanceOf(UnlimitedSeatGuard::class);
});

it('lets members join up to the plan limit and refuses the next', function (): void {
    fillSeats($this->organization, 2);

    expect($this->guard->used($this->organization))->toBe(3);
    expect(fn () => resolve(AddOrganizationMember::class)->handle($this->organization, User::factory()->create(), 'Member'))
        ->toThrow(SeatLimitReached::class);

    $this->guard->assertCanAdd($this->organization, 0);
});

it('counts a pending invitation toward the limit', function (): void {
    fillSeats($this->organization, 1);
    inviteWithinSeats($this->organization, $this->owner, 'one@example.com');

    expect($this->guard->used($this->organization))->toBe(3);
    expect(fn (): OrganizationInvitation => inviteWithinSeats($this->organization, $this->owner, 'two@example.com'))->toThrow(SeatLimitReached::class);
    expect(OrganizationInvitation::withoutOrganizationScope()->where('organization_id', $this->organization->id)->count())->toBe(1);
});

it('refuses to re-send an expired invitation when the organization is full', function (): void {
    fillSeats($this->organization, 1);
    $invitation = inviteWithinSeats($this->organization, $this->owner, 'back@example.com');
    $invitation->forceFill(['expires_at' => now()->subDay()])->save();
    fillSeats($this->organization, 1);

    expect($this->guard->used($this->organization))->toBe(3);
    expect(fn (): OrganizationInvitation => inviteWithinSeats($this->organization, $this->owner, 'back@example.com'))->toThrow(SeatLimitReached::class);

    expect($invitation->refresh()->expires_at->isPast())->toBeTrue()
        ->and($this->guard->used($this->organization))->toBe(3);
});

it('re-sends an expired invitation while a seat is free, and a live one even at the limit', function (): void {
    fillSeats($this->organization, 1);
    $invitation = inviteWithinSeats($this->organization, $this->owner, 'back@example.com');
    $invitation->forceFill(['expires_at' => now()->subDay()])->save();

    inviteWithinSeats($this->organization, $this->owner, 'back@example.com');

    expect($invitation->refresh()->expires_at->isFuture())->toBeTrue()
        ->and($this->guard->used($this->organization))->toBe(3);

    inviteWithinSeats($this->organization, $this->owner, 'back@example.com');

    expect($invitation->refresh()->expires_at->isFuture())->toBeTrue();
});

it('ignores pending invitations when the config says so, and expired or accepted ones always', function (): void {
    fillSeats($this->organization, 1);
    OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'expires_at' => now()->subDay()]);
    OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'accepted_at' => now()]);

    expect($this->guard->used($this->organization))->toBe(2);

    OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id]);
    config(['billing.seat_counts.pending_invitations' => false]);

    expect($this->guard->used($this->organization))->toBe(2);
});

it('does not count suspended members or inactive or deleted users', function (): void {
    fillSeats($this->organization, 3);
    $members = $this->organization->memberships()->where('user_id', '!=', $this->owner->id)->get();
    $members[0]->forceFill(['status' => MembershipStatus::Suspended])->save();
    $members[1]->user->forceFill(['is_active' => false])->save();
    $members[2]->user->delete();

    expect($this->guard->used($this->organization))->toBe(1);
    resolve(AddOrganizationMember::class)->handle($this->organization, User::factory()->create(), 'Member');
});

it('does not count the invitation being accepted twice', function (): void {
    fillSeats($this->organization, 1);
    $invitation = inviteWithinSeats($this->organization, $this->owner, 'late@example.com');
    $user = User::factory()->create(['email' => 'late@example.com']);

    resolve(AcceptOrganizationInvitation::class)->handle($invitation, $user);

    expect($this->guard->used($this->organization))->toBe(3)
        ->and($invitation->refresh()->accepted_at)->not->toBeNull();
});

it('rolls the acceptance back when the organization filled up meanwhile', function (): void {
    $invitation = inviteWithinSeats($this->organization, $this->owner, 'late@example.com');
    fillSeats($this->organization, 1);
    config(['billing.plans.free.max_seats' => 2]);
    Cache::flush();
    $user = User::factory()->create(['email' => 'late@example.com']);

    expect(fn () => resolve(AcceptOrganizationInvitation::class)->handle($invitation, $user))->toThrow(SeatLimitReached::class);
    expect($invitation->refresh()->accepted_at)->toBeNull();
});

it('refuses to reactivate a suspended member when full', function (): void {
    fillSeats($this->organization, 2);
    $membership = $this->organization->memberships()->where('user_id', '!=', $this->owner->id)->firstOrFail();
    $membership->forceFill(['status' => MembershipStatus::Suspended])->save();
    fillSeats($this->organization, 1);

    expect(fn () => resolve(ReactivateOrganizationMembership::class)->handle($membership))->toThrow(SeatLimitReached::class);
    expect($membership->refresh()->status)->toBe(MembershipStatus::Suspended);
});

it('has no limit on a plan without one', function (): void {
    $this->organization->forceFill(['stripe_id' => 'cus_x'])->save();
    Subscription::factory()->withPrice('price_pro_m')->create(['organization_id' => $this->organization->id]);
    fillSeats($this->organization, 6);

    $this->guard->assertCanAdd($this->organization, 50);

    expect($this->guard->limit($this->organization))->toBeNull()
        ->and($this->guard->usage($this->organization))->toBeNull();
});

it('reports usage against the limit', function (): void {
    $usage = $this->guard->usage($this->organization);

    expect($usage->used)->toBe(1)->and($usage->limit)->toBe(3);
});

it('takes the organization row lock while counting', function (): void {
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $this->guard->assertCanAdd($this->organization);

    if (DB::getDriverName() === 'pgsql') {
        expect(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'for update')))->toBeTrue();
    } else {
        expect($queries)->not->toBeEmpty();
    }
});

it('enforces the limit in every signup mode, waitlist included', function (SignupMode $mode): void {
    resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, $mode->value);
    fillSeats($this->organization, 1);
    inviteWithinSeats($this->organization, $this->owner, 'pending@example.com');

    expect(fn (): OrganizationInvitation => inviteWithinSeats($this->organization, $this->owner, 'next@example.com'))->toThrow(SeatLimitReached::class);
    expect(fn () => resolve(AddOrganizationMember::class)->handle($this->organization, User::factory()->create(), 'Member'))
        ->toThrow(SeatLimitReached::class);
})->with(SignupMode::cases());

it('shows seats on the invite page and refuses an invitation at the limit', function (): void {
    fillSeats($this->organization, 2);

    $this->actingAs($this->owner)
        ->get(route('organization-invitation.create'))
        ->assertInertia(fn ($page) => $page->where('seats.used', 3)->where('seats.limit', 3));

    $this->actingAs($this->owner)
        ->post(route('organization-invitation.store'), ['email' => 'x@example.com', 'role' => 'Member'])
        ->assertSessionHasErrors('seats');
});

it('sends no seats prop without a limit', function (): void {
    config(['billing.enabled' => false]);

    $this->actingAs($this->owner)
        ->get(route('organization-invitation.create'))
        ->assertInertia(fn ($page) => $page->where('seats', null));
});
