<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AiReservationStatus;
use App\Models\AiCreditReservation;
use App\Models\Organization;
use App\Models\User;
use App\Support\AiQuota;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\DB;

/**
 * Hold an estimate of one run's cost against the organization's monthly budget
 * before the run reaches a provider. The check and the insert share one
 * transaction behind a lock on the organization row, so two runs cannot both
 * read the same total and both be let in.
 */
final readonly class ReserveAiCredits
{
    public function __construct(
        private OrganizationContext $context,
        private AiQuota $quota,
    ) {}

    /**
     * The reason the run has to be refused, or null once its estimate is held.
     */
    public function handle(Organization $organization, User $user, string $runId): ?string
    {
        return DB::transaction(function () use ($organization, $user, $runId): ?string {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->value('id');

            return $this->context->runAs($organization, function () use ($organization, $user, $runId): ?string {
                if (AiCreditReservation::query()->where('run_id', $runId)->exists()) {
                    return null;
                }

                $estimate = max(1, config()->integer('ai.quotas.reservation_micros'));

                $reason = $this->quota->exceededReason($user, $organization, $estimate);

                if ($reason !== null) {
                    return $reason;
                }

                AiCreditReservation::query()->create([
                    'user_id' => $user->id,
                    'run_id' => $runId,
                    'amount_micros' => $estimate,
                    'status' => AiReservationStatus::Held,
                    'expires_at' => now()->addMinutes(config()->integer('ai.quotas.reservation_ttl_minutes')),
                ]);

                return null;
            });
        });
    }
}
