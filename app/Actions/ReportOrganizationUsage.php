<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\BillingGateway;
use App\Billing\CashierBillingGateway;
use App\Billing\PlanCatalog;
use App\Billing\UsageMeter;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\UsageReport;
use App\Support\OrganizationContext;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Reports an organization's metered usage to Stripe without losing or doubling
 * it. Usage is a ledger: each report is a frozen window with a stable id, so a
 * call that may or may not have arrived is sent again with the same id and
 * quantity, and Stripe drops the repeat. Stripe stops deduping after 24 hours,
 * so a row whose first attempt is older than 23 hours is never sent again.
 *
 * Known limit: usage in the last partial hour before a cancellation is not
 * billed, and a purge bills no final usage.
 */
final readonly class ReportOrganizationUsage
{
    /** Stripe's dedupe window is 24 hours; stay an hour inside it. */
    private const int RESEND_LIMIT_HOURS = 23;

    public function __construct(private BillingGateway $gateway, private PlanCatalog $catalog, private OrganizationContext $context) {}

    /**
     * @return bool false when a report was given up on, so the caller can fail the run once
     */
    public function handle(Organization $organization, ?CarbonInterface $now = null): bool
    {
        if (! config()->boolean('billing.enabled') || ! $organization->billsThroughStripe()) {
            return true;
        }

        $now ??= now();

        return $this->context->runAs($organization, fn (): bool => $this->reportAll($organization, $now));
    }

    private function reportAll(Organization $organization, CarbonInterface $now): bool
    {
        // Past due still owes for what it used; trialing and canceled do not report.
        $subscription = Subscription::query()
            ->where('type', CashierBillingGateway::SUBSCRIPTION)
            ->whereIn('stripe_status', ['active', 'past_due'])
            ->latest()
            ->first();

        if (! $subscription instanceof Subscription) {
            return true;
        }

        $clean = true;

        foreach (array_keys(config()->array('billing.meters')) as $key) {
            $meter = (string) $key;
            $eventName = config("billing.meters.{$meter}.event_name");

            if (! is_string($eventName) || $eventName === '' || ! $subscription->items()->whereIn('stripe_price', $this->prices($meter))->exists()) {
                continue;
            }

            $clean = $this->reportMeter($organization, $subscription, $meter, $eventName, $now) && $clean;
        }

        return $clean;
    }

    private function reportMeter(Organization $organization, Subscription $subscription, string $meter, string $eventName, CarbonInterface $now): bool
    {
        $clean = true;

        $pending = UsageReport::query()
            ->where('meter', $meter)
            ->whereNull('reported_at')
            ->whereNull('abandoned_at')
            ->oldest('window_start')
            ->get();

        foreach ($pending as $report) {
            if ($report->attempted_at instanceof CarbonInterface && $report->attempted_at->lt($now->copy()->subHours(self::RESEND_LIMIT_HOURS))) {
                $report->forceFill(['abandoned_at' => $now])->save();
                report(new RuntimeException("Usage report {$report->id} was not confirmed within ".self::RESEND_LIMIT_HOURS.' hours and is not resent; settle it by hand.'));
                $clean = false;

                continue;
            }

            $this->send($organization, $eventName, $report, $now);
        }

        $this->openWindow($organization, $subscription, $meter, $eventName, $now);

        return $clean;
    }

    /**
     * Freeze everything since the last window, up to the current full hour: the
     * hour in progress is still being logged.
     */
    private function openWindow(Organization $organization, Subscription $subscription, string $meter, string $eventName, CarbonInterface $now): void
    {
        $last = UsageReport::query()->where('meter', $meter)->latest('window_end')->first();

        // No usage during a trial: the first window starts when it ends.
        $start = collect([$last?->window_end, $subscription->created_at, $subscription->trial_ends_at])
            ->filter()
            ->max();
        $end = $now->copy()->startOfHour();

        if (! $start instanceof CarbonInterface || $start->gte($end)) {
            return;
        }

        $quantity = $this->source($meter)->count($organization, $start, $end);

        if ($quantity === 0) {
            return;
        }

        $report = new UsageReport();
        $report->forceFill([
            'meter' => $meter,
            'window_start' => $start,
            'window_end' => $end,
            'quantity' => $quantity,
        ])->save();

        $this->send($organization, $eventName, $report, $now);
    }

    /**
     * `attempted_at` is written before the call and never moved, so it dates the
     * first send and the 23-hour limit counts from it.
     */
    private function send(Organization $organization, string $eventName, UsageReport $report, CarbonInterface $now): void
    {
        if ($report->attempted_at === null) {
            $report->forceFill(['attempted_at' => $now])->save();
        }

        $this->gateway->reportUsage($organization, $eventName, $report->quantity, $report->id, $report->window_end->copy()->subSecond());

        $report->forceFill(['reported_at' => $now])->save();
    }

    /**
     * Every usage price of the meter, on any plan and interval.
     *
     * @return list<string>
     */
    private function prices(string $meter): array
    {
        $prices = [];

        foreach ($this->catalog->all() as $plan) {
            foreach ($plan->meteredPrices[$meter] ?? [] as $price) {
                if ($price !== null) {
                    $prices[] = $price;
                }
            }
        }

        return $prices;
    }

    private function source(string $meter): UsageMeter
    {
        $source = resolve(config()->string("billing.meters.{$meter}.source"));

        throw_unless($source instanceof UsageMeter, RuntimeException::class, "billing.meters.{$meter}.source must implement UsageMeter.");

        return $source;
    }
}
