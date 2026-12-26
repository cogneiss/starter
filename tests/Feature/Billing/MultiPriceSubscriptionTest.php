<?php

declare(strict_types=1);

use App\Actions\GrantPlanCredits;
use App\Billing\CashierBillingGateway;
use App\Billing\CurrentPlan;
use App\Billing\PlanCatalog;
use App\Billing\StripeSeatSync;
use App\Data\BillingSummaryData;
use App\Listeners\RecordBillingEvent;
use App\Models\Activity;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Events\WebhookHandled;
use Tests\Support\FakeBillingGateway;
use Tests\Support\FakeStripeHttpClient;
use Tests\Support\StripePayloads;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'billing.plans.pro.stripe_prices' => ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y'],
        'billing.plans.pro.metered_prices' => ['api_requests' => ['monthly' => 'price_use_m', 'yearly' => 'price_use_y']],
        'billing.meters.api_requests.event_name' => 'api_requests',
    ]);
});

/**
 * A subscription the webhook stored with two items: no price or quantity of its own.
 *
 * @param  list<string>  $order  the item prices, in creation order
 */
function twoItemOrganization(array $order = ['price_pro_m', 'price_use_m'], int $seats = 1): Organization
{
    $organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_fake']);
    $subscription = Subscription::factory()->create(['organization_id' => $organization->id, 'stripe_id' => 'sub_fake']);

    foreach ($order as $price) {
        SubscriptionItem::factory()->for($subscription, 'subscription')->create([
            'stripe_id' => $price === 'price_pro_m' ? 'si_plan' : 'si_usage',
            'stripe_price' => $price,
            'quantity' => $price === 'price_pro_m' ? $seats : null,
        ]);
    }

    return $organization;
}

dataset('item orders', [
    'plan first' => [['price_pro_m', 'price_use_m']],
    'usage first' => [['price_use_m', 'price_pro_m']],
]);

it('resolves the plan from the plan item, not the usage item', function (array $order): void {
    $organization = twoItemOrganization($order);
    Cache::flush();

    expect(resolve(CurrentPlan::class)->for($organization)->key)->toBe('pro');
})->with('item orders');

it('syncs seats to the plan item and never touches the usage item', function (array $order): void {
    $organization = twoItemOrganization($order);
    User::factory()->count(2)->forOrganization($organization)->create();
    $gateway = FakeBillingGateway::bind();

    resolve(StripeSeatSync::class)->sync($organization);

    expect($gateway->calls)->toBe([['updateQuantity', $organization->id, 2]]);
})->with('item orders');

it('updates the plan item quantity through Cashier', function (array $order): void {
    $organization = twoItemOrganization($order);
    $stripe = FakeStripeHttpClient::install();

    OrganizationContext::run($organization, fn () => new CashierBillingGateway()->updateQuantity($organization, 4));

    $update = collect($stripe->requests)->first(fn (array $request): bool => str_starts_with($request[1], '/v1/subscription_items/'));

    expect($update[1])->toBe('/v1/subscription_items/si_plan')
        ->and($update[2]['quantity'])->toBe(4)
        ->and(collect($stripe->requests)->where(1, '/v1/subscription_items/si_usage')->all())->toBe([])
        ->and(OrganizationContext::run($organization, fn () => SubscriptionItem::query()->where('stripe_id', 'si_plan')->value('quantity')))->toBe(4);

    FakeStripeHttpClient::uninstall();
})->with('item orders');

it('updates the plan item without proration when it is switched off', function (): void {
    config(['billing.prorate' => false]);
    $organization = twoItemOrganization();
    $stripe = FakeStripeHttpClient::install();

    OrganizationContext::run($organization, fn () => new CashierBillingGateway()->updateQuantity($organization, 3));

    $update = collect($stripe->requests)->first(fn (array $request): bool => $request[1] === '/v1/subscription_items/si_plan');

    expect($update[2]['proration_behavior'])->toBe('none');

    FakeStripeHttpClient::uninstall();
});

it('refuses to guess when no item is a catalog plan price, and names only the subscription', function (): void {
    $organization = twoItemOrganization(['price_use_m']);
    $stripe = FakeStripeHttpClient::install();

    expect(fn () => OrganizationContext::run($organization, fn () => new CashierBillingGateway()->updateQuantity($organization, 4)))
        ->toThrow(InvalidArgumentException::class, 'Subscription sub_fake has several items and none is a catalog plan price.')
        ->and($stripe->requests)->toBe([]);

    FakeStripeHttpClient::uninstall();
});

it('counts a seat sync that cannot find the plan item as failed', function (): void {
    FakeStripeHttpClient::install();
    $organization = twoItemOrganization(['price_use_m']);
    User::factory()->forOrganization($organization)->create();

    $this->artisan('billing:sync-seats')->expectsOutputToContain('1 failed')->assertFailed();

    FakeStripeHttpClient::uninstall();
});

it('tells the billing page a usage line is on the subscription', function (): void {
    $organization = twoItemOrganization();
    $plain = Organization::factory()->create(['personal' => false]);
    Subscription::factory()->withPrice('price_pro_m')->create(['organization_id' => $plain->id]);

    expect(OrganizationContext::run($organization, fn (): bool => BillingSummaryData::fromOrganization($organization)->metered))->toBeTrue()
        ->and(OrganizationContext::run($plain, fn (): bool => BillingSummaryData::fromOrganization($plain)->metered))->toBeFalse()
        ->and(OrganizationContext::run($plain, fn (): bool => BillingSummaryData::fromOrganization(Organization::factory()->create())->metered))->toBeFalse();
});

it('finds the plan line of a payload whatever its shape or position', function (): void {
    $catalog = resolve(PlanCatalog::class);
    $usage = ['price' => ['id' => 'price_use_m']];
    $plan = ['pricing' => ['price_details' => ['price' => 'price_pro_y']]];

    expect($catalog->planLineIn([$usage, $plan]))->toBe($plan)
        ->and($catalog->planLineIn([$usage]))->toBeNull()
        ->and($catalog->planLineIn(null))->toBeNull()
        ->and($catalog->priceOf($plan))->toBe('price_pro_y')
        ->and($catalog->priceOf(['price' => ['id' => 5]]))->toBeNull()
        ->and($catalog->hasMeteredLine(twoItemSubscription()))->toBeTrue();
});

function twoItemSubscription(): Subscription
{
    return OrganizationContext::run(twoItemOrganization(), fn () => Subscription::query()->firstOrFail());
}

it('audits the plan line, and the first line when none is a plan price', function (): void {
    $organization = Organization::factory()->create();
    $invoice = StripePayloads::invoice('cus_x');
    $invoice['lines']['data'] = [
        ['price' => ['id' => 'price_use_m'], 'quantity' => null],
        ['price' => ['id' => 'price_pro_m'], 'quantity' => 5],
    ];
    $other = StripePayloads::invoice('cus_x');
    $other['lines']['data'] = [['price' => ['id' => 'price_unknown'], 'quantity' => 2]];

    foreach ([$invoice, $other] as $object) {
        OrganizationContext::run($organization, fn () => resolve(RecordBillingEvent::class)->handle(
            new WebhookHandled(StripePayloads::event('invoice.payment_succeeded', $object)),
        ));
    }

    $entries = Activity::withoutOrganizationScope()->where('organization_id', $organization->id)->where('event', 'billing_event')->oldest()->get();

    expect($entries->map(fn (Activity $entry): array => [$entry->properties['after']['price'], $entry->properties['after']['quantity']])->all())
        ->toBe([['price_pro_m', 5], ['price_unknown', 2]]);
});

// Credit grants (ai layer): everything below goes when the ai layer is pruned.
it('grants the plan credit with the usage line first, and ignores a usage line on a switch', function (): void {
    config(['billing.plans.pro.ai_credit_micros' => ['monthly' => 20_000_000, 'yearly' => 240_000_000]]);
    $organization = Organization::factory()->create();
    $usage = ['price' => ['id' => 'price_use_m'], 'amount' => 900, 'proration' => false];
    $plan = ['pricing' => ['price_details' => ['price' => 'price_pro_y']], 'amount' => 1000, 'proration' => false];
    $grant = fn (string $id, string $reason, array $lines, int $subtotal = 1000): bool => OrganizationContext::run($organization, fn (): bool => resolve(GrantPlanCredits::class)->handle($organization, [
        'id' => $id,
        'billing_reason' => $reason,
        'subtotal' => $subtotal,
        'lines' => ['data' => $lines],
    ]));

    expect($grant('in_1', 'subscription_cycle', [$usage, $plan]))->toBeTrue()
        ->and($grant('in_2', 'subscription_update', [$usage, $plan]))->toBeTrue()
        ->and($grant('in_3', 'subscription_update', [$usage]))->toBeFalse()
        ->and($grant('in_4', 'subscription_cycle', [$usage]))->toBeFalse()
        ->and(OrganizationContext::run($organization, fn (): int => AiCreditLedgerEntry::balanceMicros()))->toBe(480_000_000);
});
// End of credit grants.
