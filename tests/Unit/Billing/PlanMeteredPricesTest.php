<?php

declare(strict_types=1);

use App\Billing\Plan;

it('reads the usage prices of each meter and treats blanks and junk as none', function (): void {
    $plan = Plan::fromConfig('pro', [
        'name' => 'Pro',
        'metered_prices' => [
            'api_requests' => ['monthly' => 'price_use_m', 'yearly' => ''],
            'seats' => 'junk',
            'storage' => ['monthly' => 12, 'yearly' => null],
        ],
    ]);

    expect($plan->meteredPrice('api_requests', 'monthly'))->toBe('price_use_m')
        ->and($plan->meteredPrice('api_requests', 'yearly'))->toBeNull()
        ->and($plan->meteredPrice('seats', 'monthly'))->toBeNull()
        ->and($plan->meteredPrice('storage', 'monthly'))->toBeNull()
        ->and($plan->meteredPrice('unknown', 'monthly'))->toBeNull()
        ->and($plan->meteredPriceIds())->toBe(['price_use_m']);
});

it('has no usage prices by default, and a usage price is never a plan price', function (): void {
    $plan = Plan::fromConfig('pro', ['stripe_prices' => ['monthly' => 'price_pro_m'], 'metered_prices' => ['api_requests' => ['monthly' => 'price_use_m']]]);

    expect(Plan::fromConfig('free', [])->meteredPrices)->toBe([])
        ->and(Plan::fromConfig('free', [])->meteredPriceIds())->toBe([])
        ->and($plan->hasPrice('price_use_m'))->toBeFalse()
        ->and($plan->intervalForPrice('price_use_m'))->toBeNull();
});
