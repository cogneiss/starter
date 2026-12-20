<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SupportAccessGrant;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * A grant belongs to the organization, so any member holding the permission may
 * revoke a grant a colleague gave.
 */
final readonly class SupportAccessGrantPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('support.manage');
    }

    public function create(User $user): bool
    {
        return $this->context->id() !== null && $user->can('support.manage');
    }

    public function delete(User $user, SupportAccessGrant $grant): bool
    {
        return $this->context->id() === $grant->organization_id && $user->can('support.manage');
    }
}
