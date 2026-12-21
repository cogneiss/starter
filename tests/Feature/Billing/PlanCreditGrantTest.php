<?php

declare(strict_types=1);

use App\Actions\GrantPlanCredits;
use App\Billing\PlanCatalog;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Testing\TestResponse;
use Tests\Support\StripePayloads;

beforeEach(function (): void {
    config([
        'cashier.secret' => 'sk_test_offline',
        'cashier.webhook.secret' => StripePayloads::SECRET,
        'cashier.webhook.tolerance' => 300,
        'billing.plans.pro.stripe_prices' => ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y'],
        'billing.plans.pro.ai_credit_micros' => ['monthly' => 20_000_000, 'yearly' => 240_000_000],
    ]);
});

/**
 * @param  array<string, mixed>  $invoice
 */
function postInvoicePaid(array $invoice, ?string $eventId = null): TestResponse
{
    $event = StripePayloads::event('invoice.payment_succeeded', $invoice, $eventId);

    return test()->call(
        'POST',
        route('billing.webhook'),
        server: collect(StripePayloads::headers($event))->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])->all(),
        content: json_encode($event, JSON_THROW_ON_ERROR),
    );
}

function creditBalanceOf(Organization $organization): int
{
    return OrganizationContext::run($organization, fn (): int => AiCreditLedgerEntry::balanceMicros());
}

function creditRowsOf(Organization $organization): int
{
    return OrganizationContext::run($organization, fn (): int => AiCreditLedgerEntry::query()->count());
}

it('grants the plan credit once for a paid invoice', function (): void {
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);
    $before = creditBalanceOf($organization);

    postInvoicePaid(StripePayloads::invoice('cus_one', 'in_1', 'price_pro_m', 'subscription_create', quantity: 9))->assertOk();

    expect(creditBalanceOf($organization))->toBe($before + 20_000_000);
});

it('grants the yearly amount for a yearly price', function (): void {
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);
    $before = creditBalanceOf($organization);

    postInvoicePaid(StripePayloads::invoice('cus_one', 'in_y', 'price_pro_y'))->assertOk();

    expect(creditBalanceOf($organization))->toBe($before + 240_000_000);
});

it('grants nothing when the same invoice arrives under a new event id', function (): void {
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);
    $invoice = StripePayloads::invoice('cus_one', 'in_1', 'price_pro_m');

    postInvoicePaid($invoice, 'evt_a')->assertOk();
    $rows = creditRowsOf($organization);
    postInvoicePaid($invoice, 'evt_b')->assertOk();

    expect(creditRowsOf($organization))->toBe($rows);
});

it('grants nothing for a proration, another billing reason, an unknown price or the free plan', function (string $reason, string $price): void {
    config(['billing.plans.free.stripe_prices' => ['monthly' => 'price_free', 'yearly' => null]]);
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);
    $rows = creditRowsOf($organization);

    postInvoicePaid(StripePayloads::invoice('cus_one', 'in_x', $price, $reason))->assertOk();

    expect(creditRowsOf($organization))->toBe($rows);
})->with([
    'proration' => ['subscription_update', 'price_pro_m'],
    'other billing reason' => ['manual', 'price_pro_m'],
    'unknown price' => ['subscription_cycle', 'price_unknown'],
    'free plan' => ['subscription_cycle', 'price_free'],
]);

it('grants the new interval credit for a plan switch invoice', function (): void {
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);
    $before = creditBalanceOf($organization);

    postInvoicePaid(StripePayloads::invoice('cus_one', 'in_sw', 'price_pro_y', 'subscription_update', proration: false, amount: 24_000))->assertOk();

    expect(creditBalanceOf($organization))->toBe($before + 240_000_000);
});

it('grants nothing for a seat-change update invoice', function (bool $proration, int $amount): void {
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);
    $rows = creditRowsOf($organization);

    postInvoicePaid(StripePayloads::invoice('cus_one', 'in_seat', 'price_pro_m', 'subscription_update', proration: $proration, amount: $amount))->assertOk();

    expect(creditRowsOf($organization))->toBe($rows);
})->with([
    'proration line' => [true, 500],
    'credit line' => [false, -500],
]);

it('grants nothing for an invoice without an id or a billing reason', function (): void {
    $organization = Organization::factory()->create();
    $invoice = StripePayloads::invoice('cus_one', 'in_bad', 'price_pro_m');

    expect(resolve(GrantPlanCredits::class)->handle($organization, [...$invoice, 'id' => '']))->toBeFalse()
        ->and(resolve(GrantPlanCredits::class)->handle($organization, [...$invoice, 'billing_reason' => null]))->toBeFalse();
});

it('names the interval of a plan price and none for a foreign price', function (): void {
    $plan = resolve(PlanCatalog::class)->find('pro');

    expect($plan->intervalForPrice('price_pro_y'))->toBe('yearly')
        ->and($plan->intervalForPrice('price_other'))->toBeNull();
});
