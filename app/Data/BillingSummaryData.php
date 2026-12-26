<?php

declare(strict_types=1);

namespace App\Data;

use App\Billing\CashierBillingGateway;
use App\Billing\CurrentPlan;
use App\Billing\PlanCatalog;
use App\Billing\PlanSeatGuard;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\Subscription;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the billing page shows: the plan, the subscription's state, the seats
 * the AI credit balance and the card brand with its last four digits. The Stripe customer id, the
 * subscription id and the price id never leave the server.
 *
 * Known limit: the approved schema stores no period end, so a running
 * subscription shows no renewal date and only a cancelled one shows when it
 * ends. The customer portal shows the next invoice date; storing the period end
 * means a new column on subscriptions and the webhook filling it.
 */
#[TypeScript('BillingSummary')]
final class BillingSummaryData extends Data
{
    public function __construct(
        public string $plan,
        public string $planName,
        public ?string $status,
        public int $seatsUsed,
        public int $seatsIncluded,
        public ?int $seatsMax,
        public ?string $endsAt,
        public ?string $cardBrand,
        public ?string $cardLastFour,
        public bool $onGracePeriod,
        public bool $pastDue,
        public bool $subscribed,
        public bool $hasOpenSubscription,
        public int $creditBalanceMicros,
        public bool $metered,
        public bool $onTrial,
        public ?string $trialEndsAt,
    ) {}

    public static function fromOrganization(Organization $organization): self
    {
        $plan = resolve(CurrentPlan::class)->for($organization);
        $subscription = $organization->subscription(CashierBillingGateway::SUBSCRIPTION);
        $subscription = $subscription instanceof Subscription ? $subscription : null;

        $onGracePeriod = $subscription?->onGracePeriod() ?? false;

        // A canceled row can still carry a future trial end, which Cashier
        // counts as valid. CurrentPlan rules it out the same way.
        $canceled = $subscription?->stripe_status === 'canceled';
        $onTrial = ! $canceled && ($subscription?->onTrial() ?? false);

        return new self(
            plan: $plan->key,
            planName: $plan->name,
            status: $subscription?->stripe_status,
            seatsUsed: resolve(PlanSeatGuard::class)->used($organization),
            seatsIncluded: $plan->includedSeats,
            seatsMax: $plan->maxSeats,
            endsAt: $subscription?->ends_at?->toIso8601String(),
            cardBrand: $organization->pm_type,
            cardLastFour: $organization->pm_last_four,
            onGracePeriod: $onGracePeriod,
            pastDue: $subscription?->pastDue() ?? false,
            subscribed: ! $canceled && ($subscription?->valid() ?? false),
            hasOpenSubscription: $organization->hasOpenSubscription(),
            creditBalanceMicros: AiCreditLedgerEntry::balanceMicros(),
            metered: $subscription instanceof Subscription && resolve(PlanCatalog::class)->hasMeteredLine($subscription),
            onTrial: $onTrial,
            trialEndsAt: $onTrial ? $subscription->trial_ends_at?->toIso8601String() : null,
        );
    }
}
