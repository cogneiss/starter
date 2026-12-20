<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\OrganizationExport;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * Exporting hands over everything the organization owns, so it sits behind its
 * own permission, which only the owner template carries.
 */
final readonly class OrganizationExportPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('organization.export');
    }

    public function create(User $user): bool
    {
        return $this->context->id() !== null && $user->can('organization.export');
    }

    public function download(User $user, OrganizationExport $export): bool
    {
        return $this->context->id() === $export->organization_id && $user->can('organization.export');
    }
}
