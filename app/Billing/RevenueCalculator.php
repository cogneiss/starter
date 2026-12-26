<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Subscription;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * Monthly recurring revenue, worked out from the subscriptions table.
 *
 * This is the documented exception to "never read subscriptions for a plan":
 * `CurrentPlan` answers for one organization and is cached, while revenue
 * spans every organization and must read each row once. It still goes through
 * `PlanCatalog::lineFor`, so a plan is never worked out here by hand.
 */
final readonly class RevenueCalculator
{
    private const int CHUNK = 200;

    /** @var list<string> */
    private const array PAYING_STATUSES = ['active', 'past_due'];

    public function __construct(private PlanCatalog $catalog) {}

    /**
     * What one subscription earns in a month, in micros: 0 when it is not
     * paying (a trial, unpaid, incomplete, canceled or ended), null when it is
     * paying on a plan or amount the catalog does not know.
     */
    public function mrrMicros(Subscription $subscription): ?int
    {
        if (! $this->isPaying($subscription)) {
            return 0;
        }

        $line = $this->catalog->lineFor($subscription);

        if (! $line instanceof PlanLine) {
            return null;
        }

        $amount = $line->plan->amountMicros($line->interval);

        if ($amount === null) {
            return null;
        }

        $total = $amount * $line->quantity;

        return $line->interval === 'yearly' ? intdiv($total, 12) : $total;
    }

    public function isPaying(Subscription $subscription): bool
    {
        return $subscription->type === 'default'
            && in_array($subscription->stripe_status, self::PAYING_STATUSES, true)
            && ($subscription->ends_at === null || $subscription->ends_at->isFuture());
    }

    public function isTrialing(Subscription $subscription): bool
    {
        return $subscription->type === 'default'
            && $subscription->stripe_status === 'trialing'
            && ($subscription->ends_at === null || $subscription->ends_at->isFuture());
    }

    /**
     * The value a subscription counts for now: its MRR, or the last counted
     * value when the amount is unknown. Never a silent 0 for an unpriced plan.
     */
    public function countedMicros(Subscription $subscription): int
    {
        return $this->mrrMicros($subscription) ?? $subscription->snapshot_mrr_micros;
    }

    /**
     * Every subscription of every organization, in chunks with their items.
     * The caller wraps this in `RowSecurity::bypass`.
     *
     * @param  Closure(Subscription): void  $each
     */
    public function walk(Closure $each): void
    {
        Subscription::withoutOrganizationScope()
            ->with('items')
            ->chunkById(self::CHUNK, function (Collection $subscriptions) use ($each): void {
                foreach ($subscriptions as $subscription) {
                    $each($subscription);
                }
            });
    }

    /**
     * The current figures, computed from the rows now.
     *
     * @return array{mrr_micros: int, paying: int, trialing: int, unpriced: int}
     */
    public function totals(): array
    {
        $totals = ['mrr_micros' => 0, 'paying' => 0, 'trialing' => 0, 'unpriced' => 0];

        $this->walk(function (Subscription $subscription) use (&$totals): void {
            $counted = $this->countedMicros($subscription);

            $totals['mrr_micros'] += $counted;
            $totals['paying'] += $counted > 0 ? 1 : 0;
            $totals['trialing'] += $this->isTrialing($subscription) ? 1 : 0;
            $totals['unpriced'] += $this->mrrMicros($subscription) === null ? 1 : 0;
        });

        return $totals;
    }
}
