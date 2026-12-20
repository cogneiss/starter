<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Loads the permission-to-role map across every organization.
 *
 * The map is cached once and shared by all organizations. Read with one
 * organization bound under row-level security, it would hold only that
 * organization's roles, and every other organization's members would be
 * refused until the cache expired.
 */
final class CrossOrganizationPermissionRegistrar extends PermissionRegistrar
{
    /**
     * @return Collection<int, Permission>
     */
    protected function getPermissionsWithRoles(): Collection
    {
        return RowSecurity::bypass(fn (): Collection => parent::getPermissionsWithRoles());
    }
}
