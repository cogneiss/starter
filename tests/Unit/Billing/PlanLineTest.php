<?php

declare(strict_types=1);

use App\Billing\CurrentPlan;
use App\Billing\PlanCatalog;
use App\Billing\PlanLine;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);
    $this->catalog = new PlanCatalog;
    $this->organization = Organization::factory()->create(['personal' => false]);
});

function subscriptionWith(Organization $organization, ?string $price, ?int $quantity, array $items = []): Subscription
{
    $subscription = Subscription::factory()->create([
        'organization_id' => $organization->id,
        'stripe_price' => $price,
        'quantity' => $quantity,
    ]);

    foreach ($items as [$itemPrice, $itemQuantity]) {
        SubscriptionItem::factory()->create([
            'subscription_id' => $subscription->id,
            'stripe_price' => $itemPrice,
            'quantity' => $itemQuantity,
        ]);
    }

    return $subscription;
}

it('reads a single-price subscription without touching its items', function (): void {
    $line = $this->catalog->lineFor(subscriptionWith($this->organization, 'price_pro_y', 4));

    expect($line)->toBeInstanceOf(PlanLine::class)
        ->and($line->plan->key)->toBe('pro')
        ->and($line->interval)->toBe('yearly')
        ->and($line->price)->toBe('price_pro_y')
        ->and($line->quantity)->toBe(4);
});

it('counts a null quantity as one seat', function (): void {
    expect($this->catalog->lineFor(subscriptionWith($this->organization, 'price_pro_m', null))?->quantity)->toBe(1);
});

it('gives no line for a single price the catalog does not know', function (): void {
    expect($this->catalog->lineFor(subscriptionWith($this->organization, 'price_gone', 2)))->toBeNull();
});

it('finds the catalog price among several items in either order', function (): void {
    $metered = subscriptionWith($this->organization, null, null, [['price_usage', 1], ['price_pro_m', 6]]);
    $licensed = subscriptionWith($this->organization, null, null, [['price_pro_y', 3], ['price_usage', 1]]);

    expect($this->catalog->lineFor($metered)?->quantity)->toBe(6)
        ->and($this->catalog->lineFor($metered)?->interval)->toBe('monthly')
        ->and($this->catalog->lineFor($licensed)?->quantity)->toBe(3)
        ->and($this->catalog->lineFor($licensed)?->interval)->toBe('yearly');
});

it('gives no line when no item is in the catalog or there are none', function (): void {
    $unknown = subscriptionWith($this->organization, null, null, [['price_usage', 1]]);
    $empty = subscriptionWith($this->organization, null, null);

    expect($this->catalog->lineFor($unknown))->toBeNull()
        ->and($this->catalog->lineFor($empty))->toBeNull();
});

it('resolves the current plan of a multi-price subscription through its plan item', function (): void {
    config()->set('billing.enabled', true);
    subscriptionWith($this->organization, null, null, [['price_usage', 1], ['price_pro_m', 2]]);

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('pro');
});

it('keeps the default plan, with a warning, for an unknown single price', function (): void {
    config()->set('billing.enabled', true);
    Log::spy();
    subscriptionWith($this->organization, 'price_gone', 1);

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free');

    Log::shouldHaveReceived('warning')->once();
});

it('warns with the item price ids when a multi-item subscription matches no plan', function (): void {
    config()->set('billing.enabled', true);
    Log::spy();
    subscriptionWith($this->organization, null, null, [['price_usage', 1], ['price_other', 2]]);

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free');

    Log::shouldHaveReceived('warning')->once()->with('Subscription price maps to no plan', Mockery::on(fn (array $context): bool => collect($context['items'])->sort()->values()->all() === ['price_other', 'price_usage']));
});
