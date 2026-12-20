<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\OrganizationExportStatus;
use App\Jobs\BuildOrganizationExport;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationExport;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Starts an export, one at a time per organization. Returns null when one is
 * already pending or building, which the caller turns into a 409.
 */
final readonly class RequestOrganizationExport
{
    public function handle(Organization $organization, User $requester): ?OrganizationExport
    {
        $export = DB::transaction(function () use ($organization, $requester): ?OrganizationExport {
            // The organization row is the lock: two simultaneous requests
            // queue up here and the second sees the first.
            Organization::query()->whereKey($organization->id)->lockForUpdate()->first();

            $busy = OrganizationExport::query()
                ->whereIn('status', [OrganizationExportStatus::Pending, OrganizationExportStatus::Building])
                ->exists();

            if ($busy) {
                return null;
            }

            return OrganizationExport::query()->create([
                'requested_by_id' => $requester->id,
                'status' => OrganizationExportStatus::Pending,
                'disk' => config()->string('organizations.export_disk'),
            ]);
        });

        if ($export === null) {
            return null;
        }

        Activity::query()->create([
            'organization_id' => $organization->id,
            'log_name' => 'audit',
            'description' => 'An organization data export was requested.',
            'event' => 'export.requested',
            'causer_type' => $requester->getMorphClass(),
            'causer_id' => $requester->id,
            'properties' => ['export_id' => $export->id],
        ]);

        dispatch(new BuildOrganizationExport($organization->id, $export->id));

        return $export;
    }
}
