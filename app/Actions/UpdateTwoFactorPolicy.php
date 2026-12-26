<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class UpdateTwoFactorPolicy
{
    /**
     * Mark exactly the given roles of the organization as requiring two-factor,
     * save the grace days, and write one audit entry holding both.
     *
     * @param  list<int>  $roleIds
     */
    public function handle(Organization $organization, array $roleIds, int $graceDays): Organization
    {
        return DB::transaction(function () use ($organization, $roleIds, $graceDays): Organization {
            $roles = Role::query()->where('organization_id', $organization->id);

            $roles->clone()->whereIn('id', $roleIds)->toBase()->update(['requires_two_factor' => true]);
            $roles->clone()->whereNotIn('id', $roleIds)->toBase()->update(['requires_two_factor' => false]);

            $organization->update(['two_factor_grace_days' => $graceDays]);

            OrganizationMembership::query()
                ->where('organization_id', $organization->id)
                ->where('two_factor_grace_ends_at', '>', now()->addDays($graceDays))
                ->update(['two_factor_grace_ends_at' => now()->addDays($graceDays)]);

            Activity::query()->create([
                'organization_id' => $organization->id,
                'log_name' => 'audit',
                'description' => 'security_updated Organization',
                'subject_type' => $organization->getMorphClass(),
                'subject_id' => $organization->getKey(),
                'event' => 'security_updated',
                'causer_type' => Auth::user()?->getMorphClass(),
                'causer_id' => Auth::id(),
                'properties' => ['after' => [
                    'two_factor_role_ids' => $roleIds,
                    'two_factor_grace_days' => $graceDays,
                ]],
            ]);

            return $organization;
        });
    }
}
