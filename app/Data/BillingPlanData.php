<?php

declare(strict_types=1);

namespace App\Data;

use App\Billing\Plan;
use App\Billing\PlanCatalog;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A plan the organization can start on the billing page. The Stripe price ids
 * stay on the server: the browser only learns which intervals exist.
 */
#[TypeScript('BillingPlan')]
final class BillingPlanData extends Data
{
    /**
     * @param  list<string>  $intervals
     * @param  list<string>  $meteredIntervals
     */
    public function __construct(
        public string $key,
        public string $name,
        public int $includedSeats,
        public ?int $maxSeats,
        public array $intervals,
        public ?int $trialDays,
        public bool $trialEligible,
        public array $meteredIntervals,
    ) {}

    public static function fromPlan(Plan $plan, bool $trialEligible): self
    {
        return new self(
            key: $plan->key,
            name: $plan->name,
            includedSeats: $plan->includedSeats,
            maxSeats: $plan->maxSeats,
            intervals: $plan->intervals(),
            trialDays: $plan->trialDays,
            trialEligible: $trialEligible,
            meteredIntervals: resolve(PlanCatalog::class)->meteredIntervals($plan),
        );
    }
}
