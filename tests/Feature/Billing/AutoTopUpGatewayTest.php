<?php

declare(strict_types=1);

use App\Billing\CashierBillingGateway;
use App\Enums\AutoTopUpCharge;
use App\Models\Organization;
use App\Models\Subscription;
use App\Support\OrganizationContext;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Tests\Support\FakeStripeHttpClient;

beforeEach(function (): void {
    config(['cashier.secret' => 'sk_test_offline']);
    $this->stripe = FakeStripeHttpClient::install();
    $this->gateway = new CashierBillingGateway();
    $this->organization = Organization::factory()->create(['stripe_id' => 'cus_topup']);
    resolve(OrganizationContext::class)->set($this->organization);
});

afterEach(function (): void {
    FakeStripeHttpClient::uninstall();
    resolve(OrganizationContext::class)->forget();
    Cashier::$calculatesTaxes = false;
});

/**
 * @return list<array{0: string, 1: string, 2: mixed, 3: list<string>}>
 */
function requestsTo(string $path): array
{
    return array_values(array_filter(test()->stripe->requests, fn (array $request): bool => $request[1] === $path));
}

function withSubscriptionCard(Organization $organization, ?string $card, FakeStripeHttpClient $stripe): void
{
    Subscription::factory()->for($organization)->create(['stripe_id' => 'sub_top']);
    $stripe->responses['get /v1/subscriptions/sub_top'] = [200, ['id' => 'sub_top', 'object' => 'subscription', 'default_payment_method' => $card]];
}

function withCustomerCard(?string $card, FakeStripeHttpClient $stripe): void
{
    $stripe->responses['get /v1/customers/cus_topup'] = [200, ['id' => 'cus_topup', 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => $card]]];
}

it('creates a draft with the subscription card, then fills and finalizes it, with a key per step', function (): void {
    withSubscriptionCard($this->organization, 'pm_sub', $this->stripe);

    $id = $this->gateway->createCreditInvoice($this->organization, ['credit_pack' => 'small'], 'row1');

    expect($this->stripe->paths())->toBe(['get /v1/subscriptions/sub_top', 'post /v1/invoices']);

    $this->gateway->finalizeCreditInvoice($this->organization, 'in_fake', 'price_pack', 'row1');

    $invoice = requestsTo('/v1/invoices')[0];
    $item = requestsTo('/v1/invoiceitems')[0];
    $finalize = requestsTo('/v1/invoices/in_fake/finalize')[0];

    expect($id)->toBe('in_fake')
        ->and($invoice[2])->toBe([
            'customer' => 'cus_topup',
            'collection_method' => 'charge_automatically',
            'auto_advance' => 'false',
            'pending_invoice_items_behavior' => 'exclude',
            'default_payment_method' => 'pm_sub',
            'metadata' => ['credit_pack' => 'small'],
        ])
        ->and($invoice[3])->toContain('Idempotency-Key: row1:invoice')
        ->and($item[2])->toBe(['customer' => 'cus_topup', 'invoice' => 'in_fake', 'pricing' => ['price' => 'price_pack']])
        ->and($item[3])->toContain('Idempotency-Key: row1:item')
        ->and($finalize[2])->toBe(['auto_advance' => 'false'])
        ->and($finalize[3])->toContain('Idempotency-Key: row1:finalize');
});

it('asks Stripe to calculate tax only when tax is on', function (bool $tax): void {
    Cashier::$calculatesTaxes = $tax;
    withCustomerCard('pm_cus', $this->stripe);

    $this->gateway->createCreditInvoice($this->organization, [], 'row2');

    $params = requestsTo('/v1/invoices')[0][2];

    $tax ? expect($params['automatic_tax'])->toBe(['enabled' => 'true']) : expect($params)->not->toHaveKey('automatic_tax');
})->with([true, false]);

it('falls back to the customer default card when the subscription has none', function (): void {
    withSubscriptionCard($this->organization, null, $this->stripe);
    withCustomerCard('pm_cus', $this->stripe);

    $this->gateway->createCreditInvoice($this->organization, [], 'row3');

    expect(requestsTo('/v1/invoices')[0][2]['default_payment_method'])->toBe('pm_cus');
});

it('reads an expanded payment method object as its id', function (): void {
    withSubscriptionCard($this->organization, null, $this->stripe);
    $this->stripe->responses['get /v1/subscriptions/sub_top'][1]['default_payment_method'] = ['id' => 'pm_obj', 'object' => 'payment_method'];

    $this->gateway->createCreditInvoice($this->organization, [], 'row4');

    expect(requestsTo('/v1/invoices')[0][2]['default_payment_method'])->toBe('pm_obj');

    $this->stripe->requests = [];
    $this->stripe->responses['get /v1/customers/cus_topup'] = [200, ['id' => 'cus_topup', 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => ['id' => 'pm_cobj', 'object' => 'payment_method']]]];
    $this->stripe->responses['get /v1/subscriptions/sub_top'][1]['default_payment_method'] = null;

    $this->gateway->createCreditInvoice($this->organization, [], 'row4b');

    expect(requestsTo('/v1/invoices')[0][2]['default_payment_method'])->toBe('pm_cobj');
});

it('creates nothing without a card or without a customer', function (): void {
    withCustomerCard(null, $this->stripe);

    expect($this->gateway->createCreditInvoice($this->organization, [], 'row5'))->toBeNull();

    $bare = Organization::factory()->create(['stripe_id' => null]);

    expect($this->gateway->createCreditInvoice($bare, [], 'row6'))->toBeNull()
        ->and(requestsTo('/v1/invoices'))->toBe([])
        ->and(requestsTo('/v1/invoiceitems'))->toBe([]);
});

it('pays off session and tells a paid invoice from one still open', function (string $status, AutoTopUpCharge $expected): void {
    $this->stripe->responses['post /v1/invoices/in_1/pay'] = [200, ['id' => 'in_1', 'object' => 'invoice', 'status' => $status]];

    $result = $this->gateway->payInvoice($this->organization, 'in_1', 'row7');

    $pay = requestsTo('/v1/invoices/in_1/pay')[0];

    expect($result)->toBe($expected)
        ->and($pay[2])->toBe(['off_session' => 'true'])
        ->and($pay[3])->toContain('Idempotency-Key: row7:pay');
})->with([
    'paid' => ['paid', AutoTopUpCharge::Paid],
    'open' => ['open', AutoTopUpCharge::Processing],
]);

it('calls a card exception a refusal', function (): void {
    $this->stripe->responses['post /v1/invoices/in_2/pay'] = [402, ['error' => ['type' => 'card_error', 'code' => 'authentication_required', 'message' => 'Declined by the fake.']]];

    expect($this->gateway->payInvoice($this->organization, 'in_2', 'row8'))->toBe(AutoTopUpCharge::Refused);
});

it('rethrows any other failure because the outcome is unknown', function (): void {
    $this->stripe->responses['post /v1/invoices/in_3/pay'] = [500, ['error' => ['type' => 'api_error', 'message' => 'Fake outage.']]];

    $this->gateway->payInvoice($this->organization, 'in_3', 'row9');
})->throws(ApiErrorException::class);

it('voids an open invoice, leaves a paid one and accepts a void one', function (string $status, bool $expected, int $voidCalls): void {
    $this->stripe->responses['get /v1/invoices/in_4'] = [200, ['id' => 'in_4', 'object' => 'invoice', 'status' => $status]];

    $result = $this->gateway->voidInvoice($this->organization, 'in_4', 'row10');

    $void = requestsTo('/v1/invoices/in_4/void');

    expect($result)->toBe($expected)
        ->and($void)->toHaveCount($voidCalls);

    if ($voidCalls === 1) {
        expect($void[0][3])->toContain('Idempotency-Key: row10:void');
    }
})->with([
    'open' => ['open', true, 1],
    'paid' => ['paid', false, 0],
    'void' => ['void', true, 0],
]);

it('deletes a draft and first its item, so no later invoice bills it, and accepts a draft that is gone meanwhile', function (int $status): void {
    $this->stripe->responses['get /v1/invoices/in_draft'] = [200, ['id' => 'in_draft', 'object' => 'invoice', 'status' => 'draft']];
    $this->stripe->responses['get /v1/invoiceitems'] = [200, ['object' => 'list', 'has_more' => false, 'data' => [['id' => 'ii_1', 'object' => 'invoiceitem']]]];
    $this->stripe->responses['delete /v1/invoices/in_draft'] = $status === 200
        ? [200, ['id' => 'in_draft', 'object' => 'invoice', 'deleted' => true]]
        : [404, ['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such invoice.']]];

    expect($this->gateway->voidInvoice($this->organization, 'in_draft', 'row14'))->toBeTrue()
        ->and($this->stripe->paths())->toBe(['get /v1/invoices/in_draft', 'get /v1/invoiceitems', 'delete /v1/invoiceitems/ii_1', 'delete /v1/invoices/in_draft'])
        ->and(requestsTo('/v1/invoiceitems')[0][2])->toBe(['invoice' => 'in_draft']);
})->with([200, 404]);

it('treats an invoice Stripe no longer has as void, so the row can fail', function (): void {
    $this->stripe->responses['get /v1/invoices/in_gone'] = [404, ['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such invoice.']]];

    expect($this->gateway->voidInvoice($this->organization, 'in_gone', 'row11'))->toBeTrue()
        ->and(requestsTo('/v1/invoices/in_gone/void'))->toHaveCount(0);
});

it('reads an invoice that was already paid at finalize as paid, and rethrows any other bad request', function (string $status, ?AutoTopUpCharge $expected): void {
    $this->stripe->responses['post /v1/invoices/in_5/pay'] = [400, ['error' => ['type' => 'invalid_request_error', 'code' => 'invoice_already_paid', 'message' => 'Invoice is already paid.']]];
    $this->stripe->responses['get /v1/invoices/in_5'] = [200, ['id' => 'in_5', 'object' => 'invoice', 'status' => $status]];

    if (! $expected instanceof AutoTopUpCharge) {
        expect(fn () => $this->gateway->payInvoice($this->organization, 'in_5', 'row12'))->toThrow(InvalidRequestException::class);

        return;
    }

    expect($this->gateway->payInvoice($this->organization, 'in_5', 'row12'))->toBe($expected);
})->with([
    'paid' => ['paid', AutoTopUpCharge::Paid],
    'still open' => ['open', null],
]);

it('rethrows a failed invoice lookup that is not a missing invoice, because the outcome is unknown', function (): void {
    $this->stripe->responses['get /v1/invoices/in_bad'] = [400, ['error' => ['type' => 'invalid_request_error', 'message' => 'Bad request.']]];

    expect(fn () => $this->gateway->voidInvoice($this->organization, 'in_bad', 'row13'))->toThrow(InvalidRequestException::class);
});
