<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiAutoTopUpSetting;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * Written by actions and jobs only, so there is nothing
 * to authorize beyond reading them.
 */
final readonly class AiAutoTopUpSettingPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('billing.manage');
    }

    public function view(User $user, AiAutoTopUpSetting $record): bool
    {
        return $this->context->id() === $record->organization_id && $user->can('billing.manage');
    }
}
