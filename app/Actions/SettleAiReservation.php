<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AiReservationStatus;
use App\Models\AiCreditReservation;
use App\Models\Organization;
use App\Support\OrganizationContext;

/**
 * Close the hold a run placed: settled when the real charge was written,
 * released when the run failed. Only a held reservation moves, so closing one
 * twice is a no-op.
 */
final readonly class SettleAiReservation
{
    public function __construct(private OrganizationContext $context) {}

    public function handle(Organization $organization, string $runId, AiReservationStatus $outcome = AiReservationStatus::Settled): void
    {
        $this->context->runAs($organization, fn (): int => AiCreditReservation::query()
            ->where('run_id', $runId)
            ->where('status', AiReservationStatus::Held)
            ->update([
                'status' => $outcome,
                'settled_at' => $outcome === AiReservationStatus::Settled ? now() : null,
                'updated_at' => now(),
            ]));
    }
}
