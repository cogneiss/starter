<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Activity;
use App\Models\Organization;
use Illuminate\Support\Facades\Auth;

final readonly class UpdateOrganizationSecurity
{
    /**
     * Save the network policy and idle timeout, and write one audit entry.
     * The entry holds the number of ranges and never the ranges themselves.
     *
     * @param  list<array{cidr: string, label: string|null}>  $ranges
     */
    public function handle(Organization $organization, array $ranges, ?int $idleTimeoutMinutes): Organization
    {
        $organization->update([
            'allowed_ip_ranges' => $ranges === [] ? null : $ranges,
            'idle_timeout_minutes' => $idleTimeoutMinutes,
        ]);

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
                'allowed_ip_range_count' => count($ranges),
                'idle_timeout_minutes' => $idleTimeoutMinutes,
            ]],
        ]);

        return $organization;
    }
}
