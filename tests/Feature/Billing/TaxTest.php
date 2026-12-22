<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Laravel\Cashier\Cashier;
use Tests\Support\FakeStripeHttpClient;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'billing.plans.pro.stripe_prices' => ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y'],
        'billing.plans.pro.trial_days' => null,
        'billing.credit_packs.small.stripe_price' => 'price_pack_s',
    ]);

    $this->stripe = FakeStripeHttpClient::install();
    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_tax']);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

afterEach(function (): void {
    FakeStripeHttpClient::uninstall();
});

/**
 * Start a Checkout through the route and return the session's form fields.
 *
 * @param  array<string, string>  $input
 * @return array<string, mixed>
 */
function taxCheckoutBody(string $route = 'organization-billing.checkout', array $input = ['plan' => 'pro', 'interval' => 'monthly']): array
{
    test()->actingAs(test()->owner)
        ->post(route($route), $input)
        ->assertRedirect('https://checkout.stripe.test/c/pay');

    return collect(test()->stripe->requests)->first(fn (array $request): bool => $request[1] === '/v1/checkout/sessions')[2];
}

/**
 * @return array<string, mixed>
 */
function taxPackCheckoutBody(): array
{
    return taxCheckoutBody('organization-billing.credit-pack', ['pack' => 'small']);
}

it('checkout carries no tax fields by default', function (): void {
    $body = taxCheckoutBody();

    expect($body)->not->toHaveKey('automatic_tax')
        ->not->toHaveKey('tax_id_collection')
        ->not->toHaveKey('customer_update');
});

it('credit pack checkout carries no tax fields by default', function (): void {
    $body = taxPackCheckoutBody();

    expect($body)->not->toHaveKey('automatic_tax')
        ->not->toHaveKey('tax_id_collection')
        ->not->toHaveKey('customer_update');
});

it('checkout carries the tax fields when tax is enabled', function (): void {
    Cashier::calculateTaxes();

    $body = taxCheckoutBody();

    expect($body['automatic_tax']['enabled'])->toBe('true')
        ->and($body['tax_id_collection']['enabled'])->toBe('true')
        ->and($body['billing_address_collection'])->toBe('required')
        ->and($body['customer_update'])->toEqualCanonicalizing(['address' => 'auto', 'name' => 'auto']);
});

it('credit pack checkout carries the tax fields when tax is enabled', function (): void {
    Cashier::calculateTaxes();

    $body = taxPackCheckoutBody();

    expect($body['automatic_tax']['enabled'])->toBe('true')
        ->and($body['customer_update']['address'])->toBe('auto');
});

it('trial and tax fields are sent together', function (): void {
    config()->set('billing.plans.pro.trial_days', 14);
    Cashier::calculateTaxes();

    $body = taxCheckoutBody();

    expect($body['subscription_data'])->toHaveKey('trial_end')
        ->and($body['automatic_tax']['enabled'])->toBe('true');
});

it('tax calculation does not leak into the next test', function (bool $enable): void {
    expect(Cashier::$calculatesTaxes)->toBeFalse();

    if ($enable) {
        Cashier::calculateTaxes();
    }
})->with([
    'turns tax on' => [true],
    'starts with tax off' => [false],
]);

it('the provider turns tax calculation on only behind the switch', function (bool $enabled): void {
    config()->set('billing.tax.enabled', $enabled);

    new AppServiceProvider($this->app)->register();

    expect(Cashier::$calculatesTaxes)->toBe($enabled);
})->with([true, false]);
