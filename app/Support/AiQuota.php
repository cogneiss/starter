<?php

declare(strict_types=1);

namespace App\Support;

use App\Billing\CurrentPlan;
use App\Enums\AiAuditStatus;
use App\Enums\AiReservationStatus;
use App\Models\AiAuditLog;
use App\Models\AiCreditLedgerEntry;
use App\Models\AiCreditReservation;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Lang;

/**
 * The three limits an agent request is measured against: how much one member
 * may spend in an hour, how much the organization may spend in a day, and how
 * much money it may burn in a month. Counting reads the audit log, so a limit
 * cannot be reset by anything short of time passing.
 *
 * Both queries run inside the organization bound to OrganizationContext — the
 * caller binds it, the global scope applies it.
 */
final class AiQuota
{
    /**
     * The reason the next request has to be refused, or null to let it run.
     * The month's spend, what other runs still hold and this run's estimate
     * together must fit the budget, and, when the balance is enforced, the
     * credit balance must cover the holds and the estimate.
     */
    public function exceededReason(User $user, Organization $organization, int $estimateMicros = 0): ?string
    {
        $userLimit = config()->integer('ai.quotas.user_requests_per_hour');

        if ($this->requestsSince($user, now()->subHour()) >= $userLimit) {
            return "You have used all {$userLimit} AI requests allowed in an hour.";
        }

        $organizationLimit = config()->integer('ai.quotas.org_requests_per_day');

        if ($this->requestsSince(null, now()->subDay()) >= $organizationLimit) {
            return "This organization has used all {$organizationLimit} AI requests allowed in a day.";
        }

        $budget = config()->integer('ai.quotas.org_budget_micros_per_month');

        $held = $this->heldMicros();
        $committed = $this->spentThisMonthMicros() + $held;

        if ($committed >= $budget || $committed + $estimateMicros > $budget) {
            return 'This organization has spent its AI budget for the month.';
        }

        if ($this->enforcesBalance($organization) && AiCreditLedgerEntry::balanceMicros() - $held - $estimateMicros < 0) {
            return Lang::string('ui.ai_budget.credits_exhausted');
        }

        return null;
    }

    /**
     * The zero-balance stop follows whether billing applies to the organization
     * unless `ai.credits.enforce_balance` says otherwise, so a kit without
     * Stripe, or an exempt personal organization that can never top up, never
     * blocks on an empty ledger.
     */
    private function enforcesBalance(Organization $organization): bool
    {
        $enforced = config('ai.credits.enforce_balance');

        if (! is_bool($enforced)) {
            $enforced = resolve(CurrentPlan::class)->billable($organization);
        }

        return $enforced === true;
    }

    /**
     * Requests that reached a provider inside the window. A request is a run,
     * so the several rows a tool loop writes count once; rows written before
     * run ids existed have none and count one each. Blocked requests are not
     * counted: refusing one costs nothing, so it must not push the member
     * further over the limit.
     */
    private function requestsSince(?User $user, CarbonInterface $since): int
    {
        $query = fn (): Builder => AiAuditLog::query()
            ->when($user, fn (Builder $query): Builder => $query->where('user_id', $user?->id))
            ->where('status', '!=', AiAuditStatus::Blocked)
            ->where('created_at', '>=', $since);

        return $query()->whereNotNull('run_id')->distinct()->count('run_id')
            + $query()->whereNull('run_id')->count();
    }

    /**
     * What runs still in flight have reserved and not yet been charged, in
     * micros. A hold past its expiry no longer counts, whether or not the sweep
     * has marked it released yet.
     */
    private function heldMicros(): int
    {
        return (int) AiCreditReservation::query()
            ->where('status', AiReservationStatus::Held)
            ->where('expires_at', '>', now())
            ->sum('amount_micros');
    }

    /**
     * What the organization has been charged this calendar month, in micros.
     */
    private function spentThisMonthMicros(): int
    {
        return abs((int) AiCreditLedgerEntry::query()
            ->where('delta_micros', '<', 0)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('delta_micros'));
    }
}
