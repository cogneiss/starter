<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Models\Organization;

/**
 * Grant the AI credit of a free trial: the plan's `ai_credit_micros.trial`, or
 * the monthly amount prorated to the trial length, whatever the interval. The
 * subscription id is the idempotency reference, so one subscription is granted
 * once.
 */
final readonly class GrantTrialCredits
{
    public function __construct(private PlanCatalog $catalog, private GrantAiCredits $grant) {}

    /**
     * @param  array<string, mixed>  $subscription
     */
    public function handle(Organization $organization, array $subscription): bool
    {
        $subscriptionId = $subscription['id'] ?? null;
        $price = data_get($subscription, 'items.data.0.price.id');

        if (($subscription['status'] ?? null) !== 'trialing' || ! is_string($subscriptionId) || $subscriptionId === '' || ! is_string($price)) {
            return false;
        }

        $plan = $this->catalog->forPrice($price);

        if (! $plan instanceof Plan) {
            return false;
        }

        $micros = $plan->trialCreditMicros ?? intdiv($plan->aiCreditMicros('monthly') * ($plan->trialDays ?? 0), 30);

        if ($micros <= 0) {
            return false;
        }

        $this->grant->handle($organization, $micros, "trial:{$plan->key}", null, $subscriptionId);

        return true;
    }
}
