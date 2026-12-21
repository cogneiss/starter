<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\OrganizationDomain;
use App\Models\Role;

final readonly class ResolveDomainJoinRole
{
    /**
     * The role name a domain join assigns: the domain's own role while it still
     * exists and is not a protected one, otherwise the configured default.
     */
    public function handle(OrganizationDomain $domain): string
    {
        $default = config()->string('organizations.default_join_role');

        if ($domain->join_role === null) {
            return $default;
        }

        $role = Role::query()
            ->where('organization_id', $domain->organization_id)
            ->where('name', $domain->join_role)
            ->first();

        return $role instanceof Role && ! $role->protected ? $role->name : $default;
    }
}
