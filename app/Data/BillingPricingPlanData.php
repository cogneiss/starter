<?php

declare(strict_types=1);

namespace App\Data;

use App\Billing\Plan;
use App\Billing\PlanCatalog;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A plan on the public pricing page. The Stripe price ids stay on the server:
 * the browser only learns which intervals exist and what each costs per seat.
 * A null amount means unknown, never free.
 */
#[TypeScript('BillingPricingPlan')]
final class BillingPricingPlanData extends Data
{
    /**
     * @param  list<string>  $intervals
     * @param  list<string>  $meteredIntervals
     * @param  list<string>  $features
     */
    public function __construct(
        public string $key,
        public string $name,
        public array $intervals,
        public ?int $monthlyAmountMicros,
        public ?int $yearlyAmountMicros,
        public ?int $maxSeats,
        public ?int $trialDays,
        public array $features,
        public array $meteredIntervals,
    ) {}

    public static function fromPlan(Plan $plan): self
    {
        return new self(
            key: $plan->key,
            name: $plan->name,
            intervals: $plan->intervals(),
            monthlyAmountMicros: $plan->amountMicros('monthly'),
            yearlyAmountMicros: $plan->amountMicros('yearly'),
            maxSeats: $plan->maxSeats,
            trialDays: $plan->trialDays,
            features: array_keys(array_filter($plan->features)),
            meteredIntervals: resolve(PlanCatalog::class)->meteredIntervals($plan),
        );
    }
}
