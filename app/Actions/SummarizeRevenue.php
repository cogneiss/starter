<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\PlanCatalog;
use App\Billing\RevenueCalculator;
use App\Data\BillingRevenueData;
use App\Data\BillingRevenuePointData;
use App\Models\RevenueSnapshot;
use App\Support\RowSecurity;
use Closure;
use Illuminate\Support\Collection;

/**
 * What the revenue page shows: current figures from the rows now, and the
 * history from the daily snapshots.
 */
final readonly class SummarizeRevenue
{
    private const int CHURN_DAYS = 30;

    /** A start older than this is no longer "30 days ago", so the churn reads as unknown. */
    private const int CHURN_START_MAX_AGE_DAYS = 45;

    private const int HISTORY_DAYS = 365;

    public function __construct(private RevenueCalculator $calculator, private PlanCatalog $catalog) {}

    public function current(): BillingRevenueData
    {
        $totals = RowSecurity::bypass($this->calculator->totals(...));
        $start = RevenueSnapshot::query()
            ->whereDate('captured_on', '<=', today()->subDays(self::CHURN_DAYS))
            ->whereDate('captured_on', '>=', today()->subDays(self::CHURN_START_MAX_AGE_DAYS))
            ->latest('captured_on')
            ->first();

        $window = $start instanceof RevenueSnapshot
            ? RevenueSnapshot::query()->whereDate('captured_on', '>', $start->captured_on)->get()
            : null;

        return new BillingRevenueData(
            currency: $this->catalog->currency(),
            mrrMicros: $totals['mrr_micros'],
            payingSubscriptions: $totals['paying'],
            trialingSubscriptions: $totals['trialing'],
            unpricedSubscriptions: $totals['unpriced'],
            customerChurnRate: $this->rate($window, $start?->paying_subscriptions, fn (RevenueSnapshot $day): int => $day->churned_subscriptions),
            revenueChurnRate: $this->rate($window, $start?->mrr_micros, fn (RevenueSnapshot $day): int => $day->churned_mrr_micros),
        );
    }

    /**
     * The last 365 daily snapshots, oldest first.
     *
     * @return Collection<int, RevenueSnapshot>
     */
    public function snapshots(): Collection
    {
        return RevenueSnapshot::query()
            ->latest('captured_on')
            ->limit(self::HISTORY_DAYS)
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * @param  Collection<int, RevenueSnapshot>  $snapshots  from snapshots()
     * @return list<BillingRevenuePointData>
     */
    public function daily(Collection $snapshots): array
    {
        return array_values($snapshots
            ->map(fn (RevenueSnapshot $snapshot): BillingRevenuePointData => $this->point($snapshot->captured_on->format('Y-m-d'), [$snapshot]))
            ->all());
    }

    /**
     * Movement summed per calendar month, with the MRR of the month's last snapshot.
     * A movement belongs to the day it was captured, not the day it happened.
     *
     * @param  Collection<int, RevenueSnapshot>  $snapshots  from snapshots()
     * @return list<BillingRevenuePointData>
     */
    public function monthly(Collection $snapshots): array
    {
        return array_values($snapshots
            ->groupBy(fn (RevenueSnapshot $snapshot): string => $snapshot->captured_on->format('Y-m'))
            ->map(fn (Collection $days, string $month): BillingRevenuePointData => $this->point($month, $days->values()->all()))
            ->all());
    }

    /**
     * Lost over the window divided by what was there at its start; null when
     * there is no window or nothing at its start.
     *
     * @param  Collection<int, RevenueSnapshot>|null  $window
     * @param  Closure(RevenueSnapshot): int  $lost
     */
    private function rate(?Collection $window, ?int $atStart, Closure $lost): ?float
    {
        return ! $window instanceof Collection || $atStart === null || $atStart === 0
            ? null
            : $window->sum($lost) / $atStart;
    }

    /**
     * @param  array<int, RevenueSnapshot>  $days  oldest first
     */
    private function point(string $label, array $days): BillingRevenuePointData
    {
        $last = $days[count($days) - 1];
        $new = 0;
        $expansion = 0;
        $contraction = 0;
        $churned = 0;

        foreach ($days as $day) {
            $new += $day->new_mrr_micros;
            $expansion += $day->expansion_mrr_micros;
            $contraction += $day->contraction_mrr_micros;
            $churned += $day->churned_mrr_micros;
        }

        return new BillingRevenuePointData(
            label: $label,
            mrrMicros: $last->mrr_micros,
            newMicros: $new,
            expansionMicros: $expansion,
            contractionMicros: $contraction,
            churnedMicros: $churned,
        );
    }
}
