<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\PurgesOrganizationFiles;
use App\Models\Organization;
use App\Models\TempUpload;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the bytes of an organization's temporary uploads; the rows go with
 * the organization's cascade.
 */
final class PurgeTempUploadFiles implements PurgesOrganizationFiles
{
    public function purge(Organization $organization): void
    {
        // Runs while the organization is being deleted, with none bound: bypass the policy.
        RowSecurity::bypass(fn (): bool => TempUpload::withoutOrganizationScope()
            ->where('organization_id', $organization->id)
            ->each(fn (TempUpload $upload): bool => Storage::disk($upload->disk)->delete($upload->path)));
    }
}
