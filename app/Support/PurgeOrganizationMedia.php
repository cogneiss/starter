<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\PurgesOrganizationFiles;
use App\Models\Media;
use App\Models\Organization;

/**
 * Deletes the media of an organization that is being purged. Each row goes
 * through the model so the package removes its files; the cascade alone would
 * leave them on the disk.
 */
final class PurgeOrganizationMedia implements PurgesOrganizationFiles
{
    public function purge(Organization $organization): void
    {
        // Cross-organization on purpose: the purge runs in the console with no
        // organization bound, and names the organization it empties.
        Media::withoutOrganizationScope()
            ->where('organization_id', $organization->id)
            ->each(fn (Media $media): ?bool => $media->delete());
    }
}
