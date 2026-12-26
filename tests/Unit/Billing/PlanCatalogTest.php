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

it('reads the display amounts, with a blank or negative amount as unknown', function (): void {
    config()->set('billing.plans.pro.amounts', ['monthly' => '12000000', 'yearly' => '']);
    config()->set('billing.plans.bare.amounts', ['monthly' => -5, 'yearly' => 0]);

    $plans = (new PlanCatalog)->all();

    expect($plans['free']->amountMicros('monthly'))->toBe(0)
        ->and($plans['pro']->amountMicros('monthly'))->toBe(12_000_000)
        ->and($plans['pro']->amountMicros('yearly'))->toBeNull()
        ->and($plans['bare']->amountMicros('monthly'))->toBeNull()
        ->and($plans['bare']->amountMicros('yearly'))->toBe(0);
});

it('has no amount for a plan that lists none', function (): void {
    config()->set('billing.plans', ['bare' => []]);

    expect((new PlanCatalog)->find('bare')?->amountMicros('monthly'))->toBeNull();
});

it('names the currency in upper case and falls back to USD when it is blank', function (): void {
    config()->set('cashier.currency', 'eur');
    expect((new PlanCatalog)->currency())->toBe('EUR');

    config()->set('cashier.currency', '');
    expect((new PlanCatalog)->currency())->toBe('USD');

    config()->set('cashier.currency');
    expect((new PlanCatalog)->currency())->toBe('USD');
});

it('treats an amount that is not a whole non-negative number as unknown', function (string $bad): void {
    config()->set('billing.plans.pro.amounts', ['monthly' => $bad, 'yearly' => '5000000']);

    $pro = (new PlanCatalog)->find('pro');

    expect($pro?->amountMicros('monthly'))->toBeNull()
        ->and($pro?->amountMicros('yearly'))->toBe(5_000_000);
})->with(['0.99', '-0.5', '12.50', '-1', 'abc', '1e6', '']);
