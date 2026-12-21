<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\DomainJoinMode;
use App\Enums\DomainPurpose;
use App\Models\OrganizationDomain;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationRoleRules;
use Illuminate\Validation\ValidationException;

final readonly class UpdateOrganizationDomainJoin
{
    public function __construct(private OrganizationRoleRules $roleRules) {}

    /**
     * Sets how people with this email domain may join. Only an email domain
     * joins people, and the role must exist in the organization and not be a
     * protected one, so a domain can never hand out ownership. The editor must
     * also be able to assign the role a joiner receives (the named one, or the
     * configured default), so a member who manages domains cannot mint admins.
     *
     * @throws ValidationException
     */
    public function handle(OrganizationDomain $domain, User $editor, ?DomainJoinMode $mode, ?string $role): OrganizationDomain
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

        if ($mode instanceof DomainJoinMode) {
            $this->assertEditorMayAssign($domain, $editor, $role ?? config()->string('organizations.default_join_role'));
        }

        $domain->forceFill([
            'join_mode' => $mode,
            'join_role' => $mode instanceof DomainJoinMode ? $role : null,
        ])->save();

        return $domain;
    }

    /**
     * @throws ValidationException
     */
    private function assertEditorMayAssign(OrganizationDomain $domain, User $editor, string $role): void
    {
        try {
            $this->roleRules->assertAssignable($domain->organization, $editor, $role);
        } catch (ValidationException $validationException) {
            throw ValidationException::withMessages(['join_role' => $validationException->errors()['role']]);
        }
    }
}
