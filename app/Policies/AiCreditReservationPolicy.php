<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiCreditReservation;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * A reservation is the system's own hold against the budget, written by the run
 * that raised it. Members may read one, nobody writes one through a request.
 */
final readonly class AiCreditReservationPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('ai.view');
    }

    public function view(User $user, AiCreditReservation $reservation): bool
    {
        return $this->context->id() === $reservation->organization_id && $user->can('ai.view');
    }
}
