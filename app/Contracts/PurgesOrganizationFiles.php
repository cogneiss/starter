<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Organization;

/**
 * Removes the stored files an organization owns, just before its rows are
 * force-deleted. A cascade clears the database but never the disk, so every
 * feature that stores bytes for an organization registers a purger under
 * `file_purgers` in config/organizations.php.
 */
interface PurgesOrganizationFiles
{
    public function purge(Organization $organization): void;
}
