<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Subscription;
use Closure;
use Illuminate\Database\Eloquent\Builder;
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
     * The value a subscription counts for now, and whether its amount is
     * unknown. An unpriced subscription counts its last counted value, never a
     * silent 0.
     *
     * @return array{micros: int, unpriced: bool}
     */
    public function valueOf(Subscription $subscription): array
    {
        $mrr = $this->mrrMicros($subscription);

        return ['micros' => $mrr ?? $subscription->snapshot_mrr_micros, 'unpriced' => $mrr === null];
    }

    /**
     * The subscriptions that can count: active, past due or trialing, in chunks
     * with their items. A capture also walks the rows the last snapshot counted,
     * so a canceled one can move to 0; the rest of the table is never loaded.
     * The caller wraps this in `RowSecurity::bypass`.
     *
     * @param  Closure(Subscription): void  $each
     */
    public function walk(Closure $each, bool $includeCounted = false): void
    {
        Subscription::withoutOrganizationScope()
            ->with('items')
            ->where(function (Builder $query) use ($includeCounted): void {
                $query->where(fn (Builder $live): Builder => $live->where('type', 'default')->whereIn('stripe_status', [...self::PAYING_STATUSES, 'trialing']));

                if ($includeCounted) {
                    $query->orWhere('snapshot_mrr_micros', '<>', 0);
                }
            })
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
            $value = $this->valueOf($subscription);

            $totals['mrr_micros'] += $value['micros'];
            $totals['paying'] += $value['micros'] > 0 ? 1 : 0;
            $totals['trialing'] += $this->isTrialing($subscription) ? 1 : 0;
            $totals['unpriced'] += $value['unpriced'] ? 1 : 0;
        });

        return $totals;
    }
}
