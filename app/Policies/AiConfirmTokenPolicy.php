<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiConfirmToken;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * A confirmation is addressed to one person. Reading one is gated on the bound
 * organization and on the AI permission, and then on being that person or on
 * holding the `ai.proposals.view_any` permission, which may read every
 * proposal in the organization. Whoever holds it reads; only the addressee can
 * confirm.
 *
 * Running one is not gated here: App\Actions\ConsumeConfirmToken re-checks the
 * proposed action's own ability, which is a stronger check than any verb on
 * this row would be.
 */
final readonly class AiConfirmTokenPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('ai.view');
    }

    public function view(User $user, AiConfirmToken $confirmation): bool
    {
        return $this->context->id() === $confirmation->organization_id
            && $user->can('ai.view')
            && ($confirmation->user_id === $user->id || $this->viewAll($user));
    }

    /**
     * Whether the user sees the organization's proposals rather than their own.
     */
    public function viewAll(User $user): bool
    {
        return $this->context->id() !== null
            && $user->can('ai.view')
            && $user->can('ai.proposals.view_any');
    }
}
