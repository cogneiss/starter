<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\MembershipStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * Two gates, always: the record has to be in the caller's organization, and the
 * caller has to hold the permission for the verb. Either one alone leaves a
 * hole — see .ai/rules/authorization.md.
 */
final readonly class OrganizationPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('organization.view');
    }

    public function view(User $user, Organization $organization): bool
    {
        return $this->context->id() === $organization->id && $user->can('organization.view');
    }

    public function update(User $user, Organization $organization): bool
    {
        return $this->context->id() === $organization->id && $user->can('organization.update');
    }

    public function manageBilling(User $user, Organization $organization): bool
    {
        return $this->context->id() === $organization->id && $user->can('billing.manage');
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $this->context->id() === $organization->id && $user->can('organization.delete');
    }

    /**
     * An archived organization is not the bound one, so the permission is read
     * inside the archived organization's own team.
     */
    public function restore(User $user, Organization $organization): bool
    {
        $isMember = $user->memberships()
            ->where('organization_id', $organization->id)
            ->where('status', MembershipStatus::Active)
            ->exists();

        return $isMember
            && $this->context->runAs($organization, fn (): bool => $user->can('organization.delete'));
    }
}
