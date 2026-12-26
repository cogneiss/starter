<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Whether a member of an organization is asked for two-factor authentication,
 * and how long they have to set it up. The organization-wide switch and the
 * chosen roles both feed the same grace days. Grace 0 holds at once.
 *
 * Known limit: a requirement switched off and on again does not restart a clock
 * that already ran out; the clock is never cleared. Upgrade path: clear
 * `two_factor_grace_ends_at` when the requirement stops applying. The first
 * deadline is also logged as `two_factor_grace_started` so leaving and
 * rejoining cannot renew it; `audit:prune` erases that entry after the audit
 * retention, and a rejoin after that gets a fresh clock. Upgrade path: keep
 * the first deadline on a row that outlives the membership.
 */
final readonly class TwoFactorPolicy
{
    public function applies(User $user, Organization $organization): bool
    {
        if ($organization->require_two_factor) {
            return true;
        }

        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.organization_id', $organization->id)
            ->where('roles.requires_two_factor', true)
            ->where('model_has_roles.organization_id', $organization->id)
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('model_has_roles.model_id', $user->getKey())
            ->exists();
    }

    /**
     * The end of the member's grace period, or null when there is none: the
     * requirement does not apply, grace is 0, or the clock has not started.
     */
    public function deadline(User $user, Organization $organization): ?CarbonInterface
    {
        if ($organization->two_factor_grace_days < 1 || ! $this->applies($user, $organization)) {
            return null;
        }

        return OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->first()
            ?->two_factor_grace_ends_at;
    }

    /**
     * Starts the clock at the first request while the requirement applies.
     * One conditional update, so the clock is written once and never moves.
     */
    public function startGrace(User $user, Organization $organization): void
    {
        if ($organization->two_factor_grace_days < 1) {
            return;
        }

        $deadline = now()->addDays($organization->two_factor_grace_days);
        $earlier = $this->earliestLoggedDeadline($user, $organization);

        $started = OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->whereNull('two_factor_grace_ends_at')
            ->update(['two_factor_grace_ends_at' => $earlier instanceof CarbonInterface && $earlier->lessThan($deadline) ? $earlier : $deadline]);

        if ($started === 1 && ! $earlier instanceof CarbonInterface) {
            Activity::query()->create([
                'organization_id' => $organization->id,
                'log_name' => 'audit',
                'description' => 'two_factor_grace_started Organization',
                'subject_type' => $organization->getMorphClass(),
                'subject_id' => $organization->getKey(),
                'event' => 'two_factor_grace_started',
                'causer_type' => $user->getMorphClass(),
                'causer_id' => $user->getKey(),
                'properties' => ['after' => ['deadline' => $deadline->toIso8601String()]],
            ]);
        }
    }

    /**
     * The deadline of the first grace period this person was given in this
     * organization, read from the audit log because leaving deletes the
     * membership row that held the clock.
     */
    private function earliestLoggedDeadline(User $user, Organization $organization): ?CarbonInterface
    {
        $entry = Activity::withoutOrganizationScope()
            ->where('organization_id', $organization->id)
            ->where('event', 'two_factor_grace_started')
            ->where('causer_type', $user->getMorphClass())
            ->where('causer_id', $user->getKey())
            ->oldest()
            ->first();

        $deadline = data_get($entry?->properties, 'after.deadline');

        return is_string($deadline) ? Date::parse($deadline) : null;
    }
}
