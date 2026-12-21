<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\OrganizationAccessRequest;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * Two gates, always: the request belongs to the bound organization, and the
 * user holds the permission that invites people.
 */
final readonly class OrganizationAccessRequestPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('members.invite');
    }

    public function update(User $user, OrganizationAccessRequest $request): bool
    {
        return $this->context->id() === $request->organization_id && $user->can('members.invite');
    }
}
