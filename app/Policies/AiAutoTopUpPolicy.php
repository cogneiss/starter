<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiAutoTopUp;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * Written by actions and jobs only, so there is nothing
 * to authorize beyond reading them.
 */
final readonly class AiAutoTopUpPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('billing.manage');
    }

    public function view(User $user, AiAutoTopUp $record): bool
    {
        return $this->context->id() === $record->organization_id && $user->can('billing.manage');
    }
}
