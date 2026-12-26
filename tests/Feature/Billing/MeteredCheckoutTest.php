<?php

declare(strict_types=1);

use App\Actions\StartBillingCheckout;
use App\Billing\CashierBillingGateway;
use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Data\BillingPlanData;
use App\Data\BillingPricingPlanData;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;
use Stripe\Exception\InvalidRequestException;
use Tests\Support\FakeBillingGateway;
use Tests\Support\FakeStripeHttpClient;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'billing.plans.pro.stripe_prices' => ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y'],
        'billing.plans.pro.metered_prices' => ['api_requests' => ['monthly' => null, 'yearly' => null]],
        'billing.meters.api_requests.event_name' => null,
    ]);

    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_fake']);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

function proPlan(): Plan
{
    return resolve(PlanCatalog::class)->find('pro');
}

function startCheckout(Organization $organization, string $interval): void
{
    OrganizationContext::run($organization, fn (): string => resolve(StartBillingCheckout::class)->handle($organization, test()->owner, proPlan(), $interval, 'https://app.test/back'));
}

function checkoutLines(FakeStripeHttpClient $stripe): array
{
    $session = collect($stripe->requests)->first(fn (array $request): bool => $request[1] === '/v1/checkout/sessions');

    return $session[2]['line_items'];
}

function meterOn(string $monthly = 'price_use_m', ?string $yearly = null): void
{
    config([
        'billing.meters.api_requests.event_name' => 'api_requests',
        'billing.plans.pro.metered_prices' => ['api_requests' => ['monthly' => $monthly, 'yearly' => $yearly]],
    ]);
}

it('sends the same Checkout with every meter key blank, and makes no usage call', function (): void {
    $stripe = FakeStripeHttpClient::install();

    startCheckout($this->organization, 'monthly');

    expect(checkoutLines($stripe))->toBe([['price' => 'price_pro_m', 'quantity' => 1]])
        ->and($stripe->paths())->not->toContain('post /v2/billing/meter_events');

    FakeStripeHttpClient::uninstall();
});

it('adds a usage line without a quantity when the meter is on', function (): void {
    meterOn();
    $stripe = FakeStripeHttpClient::install();

    startCheckout($this->organization, 'monthly');

    expect(checkoutLines($stripe))->toBe([['price' => 'price_pro_m', 'quantity' => 1], ['price' => 'price_use_m']]);

    FakeStripeHttpClient::uninstall();
});

it('hands the usage prices to the gateway', function (): void {
    meterOn();
    $gateway = FakeBillingGateway::bind();

    startCheckout($this->organization, 'monthly');
    startCheckout(Organization::factory()->create(['personal' => false]), 'yearly');

    expect($gateway->meteredPrices)->toBe([['price_use_m'], []]);
});

it('leaves a yearly plan with one line when there is no yearly usage price', function (): void {
    meterOn();
    $stripe = FakeStripeHttpClient::install();

    startCheckout($this->organization, 'yearly');

    expect(checkoutLines($stripe))->toBe([['price' => 'price_pro_y', 'quantity' => 1]]);

    FakeStripeHttpClient::uninstall();
});

it('keeps a usage price off while the meter has no event name', function (): void {
    meterOn();
    config(['billing.meters.api_requests.event_name' => '']);

    expect(resolve(PlanCatalog::class)->meteredPrices(proPlan(), 'monthly'))->toBe([])
        ->and(resolve(PlanCatalog::class)->meteredIntervals(proPlan()))->toBe([]);
});

it('tells the pages whether a plan is metered', function (): void {
    expect(BillingPlanData::fromPlan(proPlan(), false)->meteredIntervals)->toBe([])
        ->and(BillingPricingPlanData::fromPlan(proPlan())->meteredIntervals)->toBe([]);

    meterOn();

    expect(BillingPlanData::fromPlan(proPlan(), false)->meteredIntervals)->toBe(['monthly'])
        ->and(BillingPricingPlanData::fromPlan(proPlan())->meteredIntervals)->toBe(['monthly']);
});

it('sends a usage event with its identifier and timestamp through the adapter', function (): void {
    $stripe = FakeStripeHttpClient::install();

    new CashierBillingGateway()->reportUsage($this->organization, 'api_requests', 42, 'id-1', now()->setDate(2026, 12, 27)->setTime(10, 0));

    $request = collect($stripe->requests)->first(fn (array $request): bool => $request[1] === '/v2/billing/meter_events');

    expect($request[2])->toBe([
        'event_name' => 'api_requests',
        'payload' => ['stripe_customer_id' => 'cus_fake', 'value' => '42'],
        'identifier' => 'id-1',
        'timestamp' => '2026-12-27T10:00:00Z',
    ]);

    FakeStripeHttpClient::uninstall();
});

it('takes a repeated identifier as success, because the first call arrived', function (): void {
    $stripe = FakeStripeHttpClient::install();
    $gateway = new CashierBillingGateway();
    $at = now();

    $gateway->reportUsage($this->organization, 'api_requests', 42, 'id-1', $at);
    $gateway->reportUsage($this->organization, 'api_requests', 42, 'id-1', $at);

    expect(collect($stripe->requests)->where(1, '/v2/billing/meter_events'))->toHaveCount(2);

    FakeStripeHttpClient::uninstall();
});

it('still fails on any other rejection from Stripe', function (): void {
    $stripe = FakeStripeHttpClient::install();
    $stripe->meterError = 'archived_meter';

    expect(fn () => new CashierBillingGateway()->reportUsage($this->organization, 'api_requests', 1, 'id-2', now()))->toThrow(InvalidRequestException::class);

    FakeStripeHttpClient::uninstall();
});
