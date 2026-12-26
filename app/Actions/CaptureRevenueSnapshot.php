<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\PlanCatalog;
use App\Billing\RevenueCalculator;
use App\Models\RevenueSnapshot;
use App\Models\Subscription;
use App\Support\RowSecurity;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Writes today's revenue snapshot, once.
 *
 * Each subscription's current MRR is compared with `snapshot_mrr_micros`, the
 * value the last snapshot counted: from 0 is new, more is expansion, less but
 * above 0 is contraction. Churn is what remains, so the day still balances
 * when a purge deleted a row. The first snapshot is a baseline with no movement,
 * and it waits while any paying subscription is unpriced.
 */
final readonly class CaptureRevenueSnapshot
{
    public function __construct(private RevenueCalculator $calculator, private PlanCatalog $catalog) {}

    public function handle(): ?RevenueSnapshot
    {
        $today = today();

        if (RevenueSnapshot::query()->whereDate('captured_on', $today)->exists()) {
            return null;
        }

        try {
            // Cross-organization by design: without the bypass, row-level security returns nothing and MRR reads 0.
            return RowSecurity::bypass(fn (): ?RevenueSnapshot => DB::transaction(fn (): ?RevenueSnapshot => $this->capture($today)));
        } catch (UniqueConstraintViolationException) {
            // A concurrent run wrote today's row between the check above and the insert.
            return null;
        }
    }

    /**
     * Null when the first snapshot has to wait: a baseline taken while a paying
     * subscription is unpriced would report it as new once its amount is set.
     */
    private function capture(CarbonInterface $today): ?RevenueSnapshot
    {
        $previous = RevenueSnapshot::query()->latest('captured_on')->first();
        $tally = ['new' => 0, 'expansion' => 0, 'contraction' => 0, 'current' => 0, 'new_count' => 0, 'paying' => 0, 'trialing' => 0, 'unpriced' => 0];
        $changed = [];

        $this->calculator->walk(function (Subscription $subscription) use (&$tally, &$changed): void {
            $before = $subscription->snapshot_mrr_micros;
            $value = $this->calculator->valueOf($subscription);
            $after = $value['micros'];

            $this->classify($tally, $before, $after);

            $tally['current'] += $after;
            $tally['paying'] += $after > 0 ? 1 : 0;
            $tally['trialing'] += $this->calculator->isTrialing($subscription) ? 1 : 0;
            $tally['unpriced'] += $value['unpriced'] ? 1 : 0;

            if ($after !== $before) {
                $changed[$after][] = $subscription->id;
            }
        }, includeCounted: true);

        if (! $previous instanceof RevenueSnapshot && $tally['unpriced'] > 0) {
            return null;
        }

        // A bulk write on the base builder leaves updated_at alone: ResolveBillingStanding starts its past-due grace clock there.
        foreach ($changed as $value => $ids) {
            Subscription::withoutOrganizationScope()->whereKey($ids)->toBase()->update(['snapshot_mrr_micros' => $value]);
        }

        return $this->write($today, $previous, $tally);
    }

    /**
     * @param  array<string, int>  $tally
     */
    private function classify(array &$tally, int $before, int $after): void
    {
        if ($before === 0 && $after > 0) {
            $tally['new'] += $after;
            $tally['new_count']++;
        } elseif ($after > $before) {
            $tally['expansion'] += $after - $before;
        } elseif ($after > 0 && $after < $before) {
            $tally['contraction'] += $before - $after;
        }
    }

    /**
     * Churn is the remainder, which keeps the identity exact when a row was purged.
     * The first snapshot has no previous one and records no movement.
     *
     * @param  array<string, int>  $tally
     */
    private function write(CarbonInterface $today, ?RevenueSnapshot $previous, array $tally): RevenueSnapshot
    {
        $movement = $previous instanceof RevenueSnapshot ? 1 : 0;
        $before = ['mrr' => $previous->mrr_micros ?? 0, 'paying' => $previous->paying_subscriptions ?? 0];

        return RevenueSnapshot::query()->create([
            'captured_on' => $today,
            'currency' => $this->catalog->currency(),
            'mrr_micros' => $tally['current'],
            'new_mrr_micros' => $tally['new'] * $movement,
            'expansion_mrr_micros' => $tally['expansion'] * $movement,
            'contraction_mrr_micros' => $tally['contraction'] * $movement,
            'churned_mrr_micros' => ($before['mrr'] + $tally['new'] + $tally['expansion'] - $tally['contraction'] - $tally['current']) * $movement,
            'paying_subscriptions' => $tally['paying'],
            'new_subscriptions' => $tally['new_count'] * $movement,
            'churned_subscriptions' => ($before['paying'] + $tally['new_count'] - $tally['paying']) * $movement,
            'trialing_subscriptions' => $tally['trialing'],
            'unpriced_subscriptions' => $tally['unpriced'],
        ]);
    }
}
