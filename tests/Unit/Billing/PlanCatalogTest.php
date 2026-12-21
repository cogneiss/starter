<?php

declare(strict_types=1);

use App\Billing\PlanCatalog;

it('reads every plan from config', function (): void {
    $plans = (new PlanCatalog)->all();

    expect(array_keys($plans))->toBe(['free', 'pro'])
        ->and($plans['pro']->apiRateTier)->toBe('pro')
        ->and($plans['pro']->maxSeats)->toBeNull()
        ->and($plans['free']->maxSeats)->toBe(5)
        ->and($plans['free']->features)->toBe([]);
});

it('finds a plan by key and by price', function (): void {
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_m', 'yearly' => 'price_y']);

    $catalog = new PlanCatalog;

    expect($catalog->find('pro')?->key)->toBe('pro')
        ->and($catalog->find('nope'))->toBeNull()
        ->and($catalog->forPrice('price_y')?->key)->toBe('pro')
        ->and($catalog->forPrice('price_x'))->toBeNull();
});

it('names the default plan', function (): void {
    expect((new PlanCatalog)->default()->key)->toBe('free');
});

it('fails loudly when the default plan is unknown', function (): void {
    config()->set('billing.default_plan', 'ghost');

    (new PlanCatalog)->default();
})->throws(RuntimeException::class, 'ghost');

it('tolerates a sparse definition and skips malformed entries', function (): void {
    config()->set('billing.plans', ['bare' => [], 'junk' => 'x', 3 => []]);

    $plan = (new PlanCatalog)->all();

    expect(array_keys($plan))->toBe(['bare'])
        ->and($plan['bare']->name)->toBe('bare')
        ->and($plan['bare']->includedSeats)->toBe(0)
        ->and($plan['bare']->stripePrices)->toBe(['monthly' => null, 'yearly' => null]);
});
