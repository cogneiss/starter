<?php

declare(strict_types=1);

use App\Billing\CreditPackCatalog;
use App\Models\Activity;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\FakeBillingGateway;
use Tests\Support\StripePayloads;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'cashier.webhook.secret' => StripePayloads::SECRET,
        'cashier.webhook.tolerance' => 300,
        'billing.credit_packs.small.stripe_price' => 'price_pack_s',
        'billing.credit_packs.large.stripe_price' => null,
    ]);

    $this->gateway = FakeBillingGateway::bind();
    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_pack']);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

/**
 * @param  array<string, mixed>  $session
 */
function postCheckoutSession(string $type, array $session, ?string $eventId = null): TestResponse
{
    $event = StripePayloads::event($type, $session, $eventId);

    return test()->call(
        'POST',
        route('billing.webhook'),
        server: collect(StripePayloads::headers($event))->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])->all(),
        content: json_encode($event, JSON_THROW_ON_ERROR),
    );
}

function packBalanceOf(Organization $organization): int
{
    return OrganizationContext::run($organization, fn (): int => AiCreditLedgerEntry::balanceMicros());
}

it('lists only the packs that have a price', function (): void {
    expect(array_keys(resolve(CreditPackCatalog::class)->all()))->toBe(['small'])
        ->and(resolve(CreditPackCatalog::class)->find('large'))->toBeNull()
        ->and(resolve(CreditPackCatalog::class)->find('small')->stripePrice)->toBe('price_pack_s');
});

it('leaves out a pack whose credit is not a positive number', function (): void {
    config(['billing.credit_packs.small.credit_micros' => 0]);

    expect(resolve(CreditPackCatalog::class)->all())->toBe([]);
});

it('shows the balance and the packs on the billing page without price ids', function (): void {
    $balance = packBalanceOf($this->organization);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('summary.creditBalanceMicros', $balance)
            ->where('creditPacks.0.key', 'small')
            ->where('creditPacks.0.creditMicros', 10_000_000)
            ->missing('creditPacks.0.stripePrice')
            ->missing('creditPacks.1'));
});

it('sends the owner to a payment checkout for the pack and audits it', function (): void {
    $this->actingAs($this->owner)
        ->post(route('organization-billing.credit-pack'), ['pack' => 'small', 'success_url' => 'https://evil.test'])
        ->assertRedirect('https://checkout.test/pack');

    $entry = Activity::withoutOrganizationScope()
        ->where('organization_id', $this->organization->id)
        ->where('event', 'billing_pack_checkout_started')
        ->firstOrFail();

    expect($this->gateway->calls[0])->toBe(['paymentCheckoutUrl', $this->organization->id, ['price_pack_s', ['credit_pack' => 'small']]])
        ->and($this->gateway->returnUrls)->toBe([route('organization-billing.show'), route('organization-billing.show')])
        ->and($entry->properties['after'])->toBe(['pack' => 'small', 'credit_micros' => 10_000_000])
        ->and($entry->causer_id)->toBe($this->owner->id);
});

it('refuses a pack it cannot sell', function (array $body): void {
    $this->actingAs($this->owner)
        ->post(route('organization-billing.credit-pack'), $body)
        ->assertSessionHasErrors('pack');

    expect($this->gateway->calls)->toBe([]);
})->with([
    'unknown' => [['pack' => 'huge']],
    'no price' => [['pack' => 'large']],
    'missing' => [[]],
]);

it('is a 403 for a member who cannot manage billing', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->post(route('organization-billing.credit-pack'), ['pack' => 'small'])->assertForbidden();

    expect($this->gateway->calls)->toBe([]);
});

it('is a 404 while billing is off', function (): void {
    config(['billing.enabled' => false]);

    $this->actingAs($this->owner)->post(route('organization-billing.credit-pack'), ['pack' => 'small'])->assertNotFound();

    expect($this->gateway->calls)->toBe([]);
});

it('grants the pack credit once for a paid session, whichever event reports it', function (string $type): void {
    $before = packBalanceOf($this->organization);
    $session = StripePayloads::checkoutSession('cus_pack', 'cs_1');

    postCheckoutSession($type, $session, 'evt_a')->assertOk();
    postCheckoutSession($type, $session, 'evt_b')->assertOk();
    postCheckoutSession('checkout.session.async_payment_succeeded', $session, 'evt_c')->assertOk();

    expect(packBalanceOf($this->organization))->toBe($before + 10_000_000)
        ->and(Activity::withoutOrganizationScope()->where('organization_id', $this->organization->id)->where('event', 'billing_event')->count())->toBeGreaterThan(0);
})->with(['checkout.session.completed', 'checkout.session.async_payment_succeeded']);

it('grants nothing for an unpaid, subscription, unknown or unpriced session', function (array $overrides): void {
    $before = packBalanceOf($this->organization);
    $session = array_replace(StripePayloads::checkoutSession('cus_pack', 'cs_x'), $overrides);

    postCheckoutSession('checkout.session.completed', $session)->assertOk();

    expect(packBalanceOf($this->organization))->toBe($before);
})->with([
    'unpaid' => [['payment_status' => 'unpaid']],
    'subscription mode' => [['mode' => 'subscription']],
    'no pack' => [['metadata' => []]],
    'unknown pack' => [['metadata' => ['credit_pack' => 'huge']]],
    'unpriced pack' => [['metadata' => ['credit_pack' => 'large']]],
    'no id' => [['id' => null]],
]);

it('ignores a session for a customer it does not know', function (): void {
    $before = packBalanceOf($this->organization);

    postCheckoutSession('checkout.session.completed', StripePayloads::checkoutSession('cus_nobody'))->assertOk();

    expect(packBalanceOf($this->organization))->toBe($before);
});
