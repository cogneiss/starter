<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\PurgesOrganizationFiles;
use App\Models\Organization;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the logo directory of an organization that is being purged.
 */
final class PurgeOrganizationLogo implements PurgesOrganizationFiles
{
    public function purge(Organization $organization): void
    {
        Storage::disk('public')->deleteDirectory("organization-logos/{$organization->id}");
    }
}
