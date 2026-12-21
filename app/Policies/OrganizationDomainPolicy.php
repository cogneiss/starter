<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\OrganizationDomain;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * A verified domain decides who may join, so every action sits behind its own
 * permission and the bound organization, never one alone.
 */
final readonly class OrganizationDomainPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('domains.manage');
    }

    public function create(User $user): bool
    {
        return $this->context->id() !== null && $user->can('domains.manage');
    }

    public function verify(User $user, OrganizationDomain $domain): bool
    {
        return $this->context->id() === $domain->organization_id && $user->can('domains.manage');
    }

    public function update(User $user, OrganizationDomain $domain): bool
    {
        return $this->context->id() === $domain->organization_id && $user->can('domains.manage');
    }

    public function delete(User $user, OrganizationDomain $domain): bool
    {
        return $this->context->id() === $domain->organization_id && $user->can('domains.manage');
    }
}
