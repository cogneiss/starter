<?php

declare(strict_types=1);

namespace App\Billing;

use App\Contracts\ReportsSeatUsage;
use App\Contracts\SeatGuard;
use App\Data\SeatUsageData;
use App\Enums\MembershipStatus;
use App\Exceptions\SeatLimitReached;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Holds an organization to its plan's seat limit, and is the one place seats
 * are counted. A seat is an active membership of an active, non-deleted user,
 * plus a pending invitation; a suspended member is free. Never count
 * memberships by hand anywhere else.
 */
final readonly class PlanSeatGuard implements ReportsSeatUsage, SeatGuard
{
    public function __construct(
        private CurrentPlan $plans,
        private OrganizationContext $context,
    ) {}

    /**
     * Counts under a row lock on the organization, so two invitations sent at
     * the same moment cannot both take the last seat. The lock lasts until the
     * caller's transaction ends, which is why every caller opens one.
     */
    public function assertCanAdd(Organization $organization, int $adding = 1): void
    {
        $limit = $this->limit($organization);

        if ($limit === null) {
            return;
        }

        DB::transaction(function () use ($organization, $adding, $limit): void {
            Organization::withTrashed()->whereKey($organization->id)->lockForUpdate()->first();

            throw_if($this->used($organization) + $adding > $limit, SeatLimitReached::forSeats());
        });
    }

    public function usage(Organization $organization): ?SeatUsageData
    {
        $limit = $this->limit($organization);

        return $limit === null ? null : new SeatUsageData($this->used($organization), $limit);
    }

    /**
     * The seats the plan allows, or null when it has no limit.
     */
    public function limit(Organization $organization): ?int
    {
        return $this->plans->for($organization)->maxSeats;
    }

    /**
     * Seats taken against the limit: active members and, unless
     * `billing.seat_counts.pending_invitations` says otherwise, pending invitations.
     */
    public function used(Organization $organization): int
    {
        $pending = config()->boolean('billing.seat_counts.pending_invitations')
            ? $this->pendingInvitations($organization)
            : 0;

        return $this->activeMembers($organization) + $pending;
    }

    /**
     * The members Stripe bills for.
     */
    public function activeMembers(Organization $organization): int
    {
        return OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('status', MembershipStatus::Active)
            ->whereHas('user', fn (Builder $query) => $query->where('is_active', true))
            ->count();
    }

    public function pendingInvitations(Organization $organization): int
    {
        return $this->context->runAs($organization, fn (): int => OrganizationInvitation::query()
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->count());
    }
}
