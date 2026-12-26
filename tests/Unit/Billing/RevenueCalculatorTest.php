<?php

declare(strict_types=1);

use App\Billing\RevenueCalculator;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionItem;

beforeEach(function (): void {
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);
    config()->set('billing.plans.pro.amounts', ['monthly' => 10_000_000, 'yearly' => 100_000_000]);

    $this->calculator = resolve(RevenueCalculator::class);
});

function revenueSubscription(array $state = []): Subscription
{
    return Subscription::factory()->create([
        'organization_id' => Organization::factory()->create(['personal' => false])->id,
        'stripe_price' => 'price_pro_m',
        'quantity' => 2,
        ...$state,
    ]);
}

it('is 0 for a subscription that is not paying and null for an unknown amount', function (): void {
    expect($this->calculator->mrrMicros(revenueSubscription()))->toBe(20_000_000)
        ->and($this->calculator->mrrMicros(revenueSubscription(['stripe_status' => 'unpaid'])))->toBe(0)
        ->and($this->calculator->mrrMicros(revenueSubscription(['stripe_price' => 'price_gone'])))->toBeNull();

    config()->set('billing.plans.pro.amounts', ['monthly' => -1, 'yearly' => null]);

    expect($this->calculator->mrrMicros(revenueSubscription()))->toBeNull()
        ->and($this->calculator->mrrMicros(revenueSubscription(['stripe_price' => 'price_pro_y'])))->toBeNull();
});

it('counts an unpriced subscription at its last counted value', function (): void {
    config()->set('billing.plans.pro.amounts', ['monthly' => null, 'yearly' => null]);

    expect($this->calculator->valueOf(revenueSubscription(['snapshot_mrr_micros' => 7_000_000])))->toBe(['micros' => 7_000_000, 'unpriced' => true]);
});

it('gives a usage line no fixed MRR and does not count it as unpriced', function (): void {
    config()->set('billing.plans.pro.metered_prices', ['api_requests' => ['monthly' => 'price_use_m', 'yearly' => null]]);
    $subscription = revenueSubscription(['stripe_price' => null, 'quantity' => null]);

    foreach (['price_use_m' => null, 'price_pro_m' => 3] as $price => $quantity) {
        SubscriptionItem::factory()->for($subscription, 'subscription')->create(['stripe_price' => $price, 'quantity' => $quantity]);
    }

    expect($this->calculator->totals())->toBe(['mrr_micros' => 30_000_000, 'paying' => 1, 'trialing' => 0, 'unpriced' => 0]);
});

it('totals paying, trialing and unpriced subscriptions', function (): void {
    revenueSubscription();
    revenueSubscription(['stripe_status' => 'past_due', 'quantity' => 1]);
    revenueSubscription(['stripe_status' => 'trialing']);
    revenueSubscription(['stripe_price' => 'price_gone']);

    expect($this->calculator->totals())->toBe([
        'mrr_micros' => 30_000_000,
        'paying' => 2,
        'trialing' => 1,
        'unpriced' => 1,
    ]);
});
