<?php

declare(strict_types=1);

namespace App\Ai\Middleware;

use App\Actions\ReserveAiCredits;
use App\Actions\SettleAiReservation;
use App\Ai\Contracts\OrganizationScoped;
use App\Enums\AiAuditStatus;
use App\Enums\AiReservationStatus;
use App\Exceptions\AiPlatformDisabledException;
use App\Exceptions\AiQuotaExceededException;
use App\Models\AiAuditLog;
use App\Support\AiAvailability;
use App\Support\OrganizationContext;
use Closure;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Laravel\Ai\PendingStep;
use Throwable;

/**
 * First in the pipeline: a request that is going to be refused must not be paid
 * for. The refusal is still written to the audit log, so usage reporting shows
 * the member hitting the ceiling rather than silently going quiet.
 *
 * Middleware wraps every generation step, so only the first step is checked: a
 * run that was let in finishes its tool loop rather than dying halfway.
 *
 * The platform kill switch refuses first. A run that passes holds an estimate
 * of its cost (ReserveAiCredits), so concurrent runs cannot jointly overshoot
 * the month's budget; RecordAudit settles the hold with the real charge.
 */
final readonly class EnforceQuota
{
    public function __construct(
        private OrganizationContext $context,
        private ReserveAiCredits $reservations,
        private SettleAiReservation $settlements,
    ) {}

    public function handle(PendingStep $step, Closure $next): mixed
    {
        $agent = $step->options?->agent;

        if (! $agent instanceof OrganizationScoped || ! $step->isFirstStep()) {
            return $next($step);
        }

        return $this->context->runAs($agent->organization, function () use ($agent, $step, $next): mixed {
            $runId = $step->invocationId ?? (string) Str::uuid();

            $killed = AiAvailability::killed();

            $reason = $killed
                ? Lang::string('ui.ai_budget.platform_disabled')
                : $this->reservations->handle($agent->organization, $agent->user, $runId);

            if ($reason !== null) {
                AiAuditLog::query()->create([
                    'user_id' => $agent->user->id,
                    'agent' => $agent::class,
                    'status' => AiAuditStatus::Blocked,
                    'blocked_reason' => $reason,
                ]);

                throw $killed ? new AiPlatformDisabledException($reason) : new AiQuotaExceededException($reason);
            }

            try {
                return $next($step);
            } catch (Throwable $throwable) {
                $this->settlements->handle($agent->organization, $runId, AiReservationStatus::Released);

                throw $throwable;
            }
        });
    }
}
