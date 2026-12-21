<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\DomainJoinMode;
use App\Enums\DomainPurpose;
use App\Models\OrganizationDomain;
use App\Models\Role;
use Illuminate\Validation\ValidationException;

final readonly class UpdateOrganizationDomainJoin
{
    /**
     * Sets how people with this email domain may join. Only an email domain
     * joins people, and the role must exist in the organization and not be a
     * protected one, so a domain can never hand out ownership.
     *
     * @throws ValidationException
     */
    public function handle(OrganizationDomain $domain, ?DomainJoinMode $mode, ?string $role): OrganizationDomain
    {
        if ($mode instanceof DomainJoinMode && $domain->purpose !== DomainPurpose::Email) {
            throw ValidationException::withMessages(['join_mode' => __('ui.domain_join.email_only')]);
        }

        if ($role !== null) {
            $found = Role::query()
                ->where('organization_id', $domain->organization_id)
                ->where('name', $role)
                ->first();

            if (! $found instanceof Role || $found->protected) {
                throw ValidationException::withMessages(['join_role' => __('ui.domain_join.invalid_role')]);
            }
        }

        $domain->forceFill([
            'join_mode' => $mode,
            'join_role' => $mode instanceof DomainJoinMode ? $role : null,
        ])->save();

        return $domain;
    }
}
