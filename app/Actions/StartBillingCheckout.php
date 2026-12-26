<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\BillingGateway;
use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Billing\PlanSeatGuard;
use App\Billing\TrialEligibility;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final readonly class StartBillingCheckout
{
    public function __construct(private BillingGateway $gateway, private PlanSeatGuard $seats, private TrialEligibility $trials, private PlanCatalog $catalog) {}

    /**
     * Ask Stripe for a hosted Checkout page and write one audit entry. The
     * return URLs are fixed by the caller, never request input. The quantity is
     * the active members, at least one.
     *
     * @param  'monthly'|'yearly'  $interval
     *
     * @throws ValidationException when the organization already has an open subscription, the
     *                             plan has no price for the interval, or the plan has fewer seats than are in use
     */
    public function handle(Organization $organization, User $actor, Plan $plan, string $interval, string $returnUrl): string
    {
        $price = $plan->stripePrices[$interval];

        if ($organization->hasOpenSubscription()) {
            throw ValidationException::withMessages(['plan' => __('ui.billing.already_subscribed')]);
        }

        if ($price === null) {
            throw ValidationException::withMessages(['interval' => __('ui.billing.no_price')]);
        }

        $used = $this->seats->used($organization);

        if ($plan->maxSeats !== null && $used > $plan->maxSeats) {
            throw ValidationException::withMessages(['plan' => __('ui.billing.too_many_seats', ['max' => $plan->maxSeats, 'used' => $used])]);
        }

        $quantity = max($this->seats->activeMembers($organization), 1);

        $trialDays = $this->trials->for($organization, $plan) ? $plan->trialDays : null;

        $url = $this->gateway->checkoutUrl($organization, $price, $quantity, $returnUrl, $returnUrl, $trialDays, $this->catalog->meteredPrices($plan, $interval));

        Activity::query()->create([
            'organization_id' => $organization->id,
            'log_name' => 'audit',
            'description' => 'billing_checkout_started Organization',
            'subject_type' => $organization->getMorphClass(),
            'subject_id' => $organization->getKey(),
            'event' => 'billing_checkout_started',
            'causer_type' => $actor->getMorphClass(),
            'causer_id' => $actor->getKey(),
            'properties' => ['after' => [
                'plan' => $plan->key,
                'interval' => $interval,
                'quantity' => $quantity,
            ]],
        ]);

        return $url;
    }
}
