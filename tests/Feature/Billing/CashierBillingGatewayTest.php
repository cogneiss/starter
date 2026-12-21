<?php

declare(strict_types=1);

use App\Billing\BillingGateway;
use App\Billing\CashierBillingGateway;
use App\Jobs\SyncOrganizationSubscription;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Support\OrganizationContext;
use Tests\Support\FakeBillingGateway;
use Tests\Support\FakeStripeHttpClient;

beforeEach(function (): void {
    config(['cashier.secret' => 'sk_test_offline']);
    $this->stripe = FakeStripeHttpClient::install();
});

afterEach(function (): void {
    FakeStripeHttpClient::uninstall();
});

function billedOrganization(?DateTimeInterface $endsAt = null): Organization
{
    $organization = Organization::factory()->create(['stripe_id' => 'cus_fake']);
    $subscription = Subscription::factory()->for($organization)->create(['stripe_id' => 'sub_fake', 'stripe_price' => 'price_pro', 'quantity' => 2, 'ends_at' => $endsAt]);
    SubscriptionItem::factory()->for($subscription, 'subscription')->create(['stripe_id' => 'si_fake', 'stripe_price' => 'price_pro', 'quantity' => 2]);

    return $organization;
}

it('resolves the Cashier adapter by default', function (): void {
    expect(resolve(BillingGateway::class))->toBeInstanceOf(CashierBillingGateway::class);
});

it('creates the customer and a checkout session, and returns its url', function (): void {
    $organization = Organization::factory()->create();

    $url = new CashierBillingGateway()->checkoutUrl($organization, 'price_pro', 5, 'https://app.test/ok', 'https://app.test/no');

    expect($url)->toBe('https://checkout.stripe.test/c/pay')
        ->and($organization->refresh()->stripe_id)->toBe('cus_fake')
        ->and($this->stripe->paths())->toContain('post /v1/customers', 'post /v1/checkout/sessions');
});

it('creates a payment checkout session carrying the metadata', function (): void {
    $organization = Organization::factory()->create(['stripe_id' => 'cus_fake']);

    $url = new CashierBillingGateway()->paymentCheckoutUrl($organization, 'price_pack', ['credit_pack' => 'small'], 'https://app.test/ok', 'https://app.test/no');

    $session = collect($this->stripe->requests)->first(fn (array $request): bool => $request[1] === '/v1/checkout/sessions');

    expect($url)->toBe('https://checkout.stripe.test/c/pay')
        ->and($session[2]['mode'])->toBe('payment')
        ->and($session[2]['metadata'])->toBe(['credit_pack' => 'small'])
        ->and($session[2]['line_items'][0]['price'])->toBe('price_pack');
});

it('returns the customer portal url', function (): void {
    $organization = Organization::factory()->create(['stripe_id' => 'cus_fake']);

    expect(new CashierBillingGateway()->portalUrl($organization, 'https://app.test/back'))->toBe('https://billing.stripe.test/p/session');
});

it('updates the quantity, and does nothing without a subscription', function (): void {
    $organization = billedOrganization();
    $gateway = new CashierBillingGateway();

    OrganizationContext::run($organization, fn () => $gateway->updateQuantity($organization, 9));

    expect(OrganizationContext::run($organization, fn () => Subscription::query()->firstOrFail()->quantity))->toBe(9);

    $this->stripe->requests = [];
    $bare = Organization::factory()->create(['stripe_id' => 'cus_bare']);
    OrganizationContext::run($bare, fn () => $gateway->updateQuantity($bare, 4));

    expect($this->stripe->requests)->toBe([]);
});

it('can change the quantity without proration', function (): void {
    config(['billing.prorate' => false]);
    $organization = billedOrganization();

    OrganizationContext::run($organization, fn () => new CashierBillingGateway()->updateQuantity($organization, 7));

    expect(OrganizationContext::run($organization, fn () => Subscription::query()->firstOrFail()->quantity))->toBe(7)
        ->and(json_encode($this->stripe->requests))->toContain('none');
});

it('cancels at the period end once, and resumes inside the grace period', function (): void {
    $organization = billedOrganization();
    $gateway = new CashierBillingGateway();

    OrganizationContext::run($organization, function () use ($organization, $gateway): void {
        $gateway->cancelAtPeriodEnd($organization);
        expect(Subscription::query()->firstOrFail()->onGracePeriod())->toBeTrue();

        $before = count($this->stripe->requests);
        $gateway->cancelAtPeriodEnd($organization);
        expect($this->stripe->requests)->toHaveCount($before);

        $gateway->resume($organization);
        expect(Subscription::query()->firstOrFail()->onGracePeriod())->toBeFalse();

        $before = count($this->stripe->requests);
        $gateway->resume($organization);
        expect($this->stripe->requests)->toHaveCount($before);
    });
});

it('cancels immediately', function (): void {
    $organization = billedOrganization();

    OrganizationContext::run($organization, fn () => new CashierBillingGateway()->cancelNow($organization));

    expect(OrganizationContext::run($organization, fn () => Subscription::query()->firstOrFail()->ended()))->toBeTrue()
        ->and($this->stripe->paths())->toContain('delete /v1/subscriptions/sub_fake');
});

it('does not call Stripe to cancel a subscription that has already ended', function (): void {
    $organization = billedOrganization(now()->subDays(5));

    OrganizationContext::run($organization, function () use ($organization): void {
        Subscription::query()->firstOrFail()->forceFill(['stripe_status' => 'canceled'])->save();
        new CashierBillingGateway()->cancelNow($organization);
    });

    expect($this->stripe->requests)->toBe([]);
});

it('leaves an organization without a subscription alone on every call', function (): void {
    $organization = Organization::factory()->create(['stripe_id' => 'cus_bare']);
    $gateway = new CashierBillingGateway();

    OrganizationContext::run($organization, function () use ($organization, $gateway): void {
        $gateway->cancelNow($organization);
        $gateway->cancelAtPeriodEnd($organization);
        $gateway->resume($organization);
    });

    expect($this->stripe->requests)->toBe([]);
});

it('runs the lifecycle job for an archived organization through the gateway', function (): void {
    $fake = FakeBillingGateway::bind();
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);
    $organization->delete();

    new SyncOrganizationSubscription($organization->id, SyncOrganizationSubscription::CANCEL_AT_PERIOD_END)->handle($fake);
    new SyncOrganizationSubscription($organization->id, SyncOrganizationSubscription::RESUME)->handle($fake);

    expect($fake->methods())->toBe(['cancelAtPeriodEnd', 'resume']);
});

it('records what the fake gateway was asked', function (): void {
    $fake = FakeBillingGateway::bind();
    $organization = Organization::factory()->create();

    expect($fake->checkoutUrl($organization, 'price_x', 2, 'a', 'b'))->toContain('checkout')
        ->and($fake->portalUrl($organization, 'back'))->toContain('portal');

    $fake->updateQuantity($organization, 3);

    expect($fake->methods())->toBe(['checkoutUrl', 'portalUrl', 'updateQuantity']);
});
