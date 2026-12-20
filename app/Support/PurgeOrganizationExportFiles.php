<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\PurgesOrganizationFiles;
use App\Models\Organization;
use App\Models\OrganizationExport;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the export archives of an organization that is being purged.
 */
final class PurgeOrganizationExportFiles implements PurgesOrganizationFiles
{
    public function purge(Organization $organization): void
    {
        $disks = [config()->string('organizations.export_disk')];

        $exports = RowSecurity::bypass(fn () => OrganizationExport::withoutOrganizationScope()->where('organization_id', $organization->id)->get());

        foreach ($exports as $export) {
            $disks[] = $export->disk;
        }

        foreach (array_unique($disks) as $disk) {
            Storage::disk($disk)->deleteDirectory("organization-exports/{$organization->id}");
        }
    }
}
