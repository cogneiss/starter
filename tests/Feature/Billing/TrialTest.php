<?php

declare(strict_types=1);

use App\Actions\ResolveBillingStanding;
use App\Billing\CurrentPlan;
use App\Billing\PlanCatalog;
use App\Billing\TrialEligibility;
use App\Enums\BillingStanding;
use App\Models\Activity;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\TrialEndingNotification;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\FakeStripeHttpClient;
use Tests\Support\StripePayloads;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'cashier.webhook.secret' => StripePayloads::SECRET,
        'cashier.webhook.tolerance' => 300,
        'billing.plans.pro.stripe_prices' => ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y'],
        'billing.plans.pro.ai_credit_micros' => ['monthly' => 20_000_000, 'yearly' => 240_000_000],
        'billing.plans.pro.trial_days' => 14,
    ]);

    $this->stripe = FakeStripeHttpClient::install();
    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_trial']);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

afterEach(function (): void {
    FakeStripeHttpClient::uninstall();
});

/**
 * Start Checkout through the route and return the session's form fields.
 *
 * @return array<string, mixed>
 */
function trialCheckoutBody(): array
{
    test()->actingAs(test()->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'monthly'])
        ->assertRedirect('https://checkout.stripe.test/c/pay');

    return collect(test()->stripe->requests)->first(fn (array $request): bool => $request[1] === '/v1/checkout/sessions')[2];
}

/**
 * @param  array<string, mixed>  $object
 */
function postTrialWebhook(string $type, array $object, ?string $secret = null): TestResponse
{
    $event = StripePayloads::event($type, $object);

    return test()->call(
        'POST',
        route('billing.webhook'),
        server: collect(StripePayloads::headers($event, $secret))->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])->all(),
        content: json_encode($event, JSON_THROW_ON_ERROR),
    );
}

/**
 * @return array<string, mixed>
 */
function trialSubscription(string $price = 'price_pro_m', string $status = 'trialing', string $customer = 'cus_trial'): array
{
    return [
        ...StripePayloads::subscription($customer, 'sub_trial', $price, status: $status),
        'trial_end' => now()->addDays(3)->getTimestamp(),
    ];
}

/**
 * @return list<array{int, string|null}>
 */
function trialLedgerRows(): array
{
    return OrganizationContext::run(test()->organization, fn (): array => AiCreditLedgerEntry::query()
        ->whereNotNull('external_reference')
        ->get()
        ->map(fn (AiCreditLedgerEntry $entry): array => [$entry->delta_micros, $entry->external_reference])
        ->all());
}

/**
 * @param  array<string, mixed>  $extra
 */
function postTrialInvoice(array $extra): void
{
    postTrialWebhook('invoice.payment_succeeded', [
        ...StripePayloads::invoice('cus_trial', 'in_trial', 'price_pro_m', 'subscription_create'),
        ...$extra,
    ])->assertOk();
}

it('an eligible organization starts checkout with a trial', function (): void {
    $body = trialCheckoutBody();

    expect(abs($body['subscription_data']['trial_end'] - now()->addDays(14)->getTimestamp()))->toBeLessThanOrEqual(120);
});

it('a trial checkout cancels when the payment method is missing', function (): void {
    expect(trialCheckoutBody()['subscription_data']['trial_settings']['end_behavior']['missing_payment_method'])->toBe('cancel');
});

it('an organization that subscribed before gets no trial', function (): void {
    Subscription::factory()->canceled()->create(['organization_id' => $this->organization->id]);

    $data = trialCheckoutBody()['subscription_data'];

    expect($data)->not->toHaveKey('trial_end')->not->toHaveKey('trial_settings');
});

it('a plan without trial days starts no trial', function (): void {
    config()->set('billing.plans.pro.trial_days');

    $data = trialCheckoutBody()['subscription_data'];

    expect($data)->not->toHaveKey('trial_end')->not->toHaveKey('trial_settings');
});

it('a trial shorter than three days is refused', function (int $days): void {
    config()->set('billing.plans.pro.trial_days', $days);

    expect(fn (): array => new PlanCatalog()->all())
        ->toThrow(InvalidArgumentException::class, 'billing.plans.pro.trial_days must be at least 3');
})->with([1, 2, -5]);

it('trial days are read from configuration', function (mixed $configured, ?int $days): void {
    config()->set('billing.plans.pro.trial_days', $configured);

    expect(new PlanCatalog()->find('pro')?->trialDays)->toBe($days);
})->with([
    'null' => [null, null],
    'blank' => ['', null],
    'zero' => [0, null],
    'integer' => [14, 14],
    'string' => ['14', 14],
]);

it('an organization billing does not apply to is not eligible', function (bool $enabled, bool $personal): void {
    config()->set('billing.enabled', $enabled);
    $this->organization->forceFill(['personal' => $personal])->save();

    $plan = resolve(PlanCatalog::class)->find('pro');

    expect(resolve(TrialEligibility::class)->for($this->organization, $plan))->toBeFalse();
})->with([
    'billing disabled' => [false, false],
    'exempt personal organization' => [true, true],
]);

it('a trialing organization has the paid plan and good standing', function (): void {
    Subscription::factory()->withPrice('price_pro_m')->create([
        'organization_id' => $this->organization->id,
        'stripe_status' => 'trialing',
        'trial_ends_at' => now()->addDays(10),
    ]);

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('pro')
        ->and(resolve(ResolveBillingStanding::class)->handle($this->organization))->toBe(BillingStanding::Good);
});

it('a zero subtotal invoice grants no period credits', function (): void {
    postTrialInvoice(['subtotal' => 0, 'amount_paid' => 0]);

    expect(trialLedgerRows())->toBe([]);
});

it('a fully discounted invoice still grants period credits', function (): void {
    postTrialInvoice(['subtotal' => 2_000, 'amount_paid' => 0]);

    expect(trialLedgerRows())->toBe([[20_000_000, 'in_trial']]);
});

it('an invoice without a subtotal still grants period credits', function (): void {
    postTrialInvoice([]);

    expect(trialLedgerRows())->toBe([[20_000_000, 'in_trial']]);
});

it('a trialing subscription grants prorated trial credits', function (): void {
    postTrialWebhook('customer.subscription.created', trialSubscription())->assertOk();

    expect(trialLedgerRows())->toBe([[9_333_333, 'sub_trial']]);
});

it('a yearly trial grants the same prorated credits', function (): void {
    postTrialWebhook('customer.subscription.created', trialSubscription('price_pro_y'))->assertOk();

    expect(trialLedgerRows())->toBe([[9_333_333, 'sub_trial']]);
});

it('a second trial event for the same subscription grants nothing more', function (): void {
    postTrialWebhook('customer.subscription.created', trialSubscription())->assertOk();
    postTrialWebhook('customer.subscription.created', trialSubscription())->assertOk();

    expect(trialLedgerRows())->toBe([[9_333_333, 'sub_trial']]);
});

it('a configured trial amount replaces the proration', function (): void {
    config()->set('billing.plans.pro.ai_credit_micros.trial', 5_000_000);

    postTrialWebhook('customer.subscription.created', trialSubscription())->assertOk();

    expect(trialLedgerRows())->toBe([[5_000_000, 'sub_trial']]);
});

it('a trial with nothing to grant writes no ledger row', function (string $key, ?int $value): void {
    config()->set($key, $value);

    postTrialWebhook('customer.subscription.created', trialSubscription())->assertOk();

    expect(trialLedgerRows())->toBe([]);
})->with([
    'trial amount of zero' => ['billing.plans.pro.ai_credit_micros.trial', 0],
    'no trial days and no amount' => ['billing.plans.pro.trial_days', null],
]);

it('an active subscription grants no trial credits', function (): void {
    postTrialWebhook('customer.subscription.created', trialSubscription(status: 'active'))->assertOk();

    expect(trialLedgerRows())->toBe([]);
});

it('a trial on an unknown price grants nothing', function (): void {
    postTrialWebhook('customer.subscription.created', trialSubscription('price_unknown'))->assertOk();

    expect(trialLedgerRows())->toBe([]);
});

it('trial ending notifies the owners', function (): void {
    Notification::fake();
    $second = User::factory()->forOrganization($this->organization)->create();
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();
    $outsider = User::factory()->forOrganization(Organization::factory()->create())->create();
    $subscription = trialSubscription();

    postTrialWebhook('customer.subscription.trial_will_end', $subscription)->assertOk();

    Notification::assertSentToTimes($this->owner, TrialEndingNotification::class, 1);
    Notification::assertSentToTimes($second, TrialEndingNotification::class, 1);
    Notification::assertNotSentTo([$member, $outsider], TrialEndingNotification::class);
    Notification::assertSentTo($this->owner, TrialEndingNotification::class, function (TrialEndingNotification $notification, array $channels): bool {
        $mail = $notification->toMail($this->owner);

        return $channels === ['mail']
            && str_contains($mail->subject, $this->organization->name)
            && str_contains($mail->introLines[0], now()->addDays(3)->toFormattedDateString())
            && $mail->actionUrl === route('organization-billing.show');
    });
});

it('a second trial ending event notifies nobody', function (): void {
    Notification::fake();

    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription())->assertOk();
    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription())->assertOk();

    Notification::assertCount(1);
});

it('trial ending is audited', function (): void {
    Notification::fake();

    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription())->assertOk();

    $entries = Activity::withoutOrganizationScope()
        ->where('organization_id', $this->organization->id)
        ->where('event', 'billing_event')
        ->get();

    expect($entries)->toHaveCount(1)
        ->and($entries->first()->properties['after']['type'])->toBe('customer.subscription.trial_will_end');
});

it('trial ending for an unknown customer is ignored', function (): void {
    Notification::fake();

    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription(customer: 'cus_nobody'))->assertOk();

    Notification::assertNothingSent();
});

it('trial ending with a bad signature is rejected', function (): void {
    Notification::fake();

    $status = postTrialWebhook('customer.subscription.trial_will_end', trialSubscription(), 'whsec_wrong')->status();

    expect($status)->toBeGreaterThanOrEqual(400);
    Notification::assertNothingSent();
});

it('the billing page shows the trial state', function (): void {
    $endsAt = now()->addDays(10);
    Subscription::factory()->withPrice('price_pro_m')->create([
        'organization_id' => $this->organization->id,
        'stripe_status' => 'trialing',
        'trial_ends_at' => $endsAt,
    ]);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('summary.onTrial', true)
            ->where('summary.trialEndsAt', $endsAt->toIso8601String()));
});

it('plan cards expose trial eligibility', function (): void {
    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('plans.0.trialDays', 14)
            ->where('plans.0.trialEligible', true)
            ->where('summary.onTrial', false)
            ->where('summary.trialEndsAt', null));

    Subscription::factory()->canceled()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('plans.0.trialDays', 14)
            ->where('plans.0.trialEligible', false));
});

it('trial strings exist in every locale', function (): void {
    $keys = fn (string $locale): array => collect(require lang_path("{$locale}/ui.php"))['billing'];
    $trial = fn (string $locale): array => collect(array_keys($keys($locale)))
        ->filter(fn (string $key): bool => str_starts_with($key, 'trial_'))
        ->sort()
        ->values()
        ->all();

    expect($trial('en'))->not->toBeEmpty()->toBe($trial('nl'));
});
