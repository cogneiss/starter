<?php

declare(strict_types=1);

use App\Actions\ResolveBillingStanding;
use App\Billing\CurrentPlan;
use App\Billing\PlanCatalog;
use App\Billing\TrialEligibility;
use App\Enums\BillingStanding;
use App\Enums\MembershipStatus;
use App\Models\Activity;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\TrialEndingNotification;
use App\Support\OrganizationContext;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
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

it('an organization gets one trial grant across subscriptions', function (): void {
    foreach (['sub_1', 'sub_2', 'sub_3'] as $id) {
        postTrialWebhook('customer.subscription.created', StripePayloads::subscription('cus_trial', $id, 'price_pro_m', status: 'trialing'))->assertOk();
    }

    expect(trialLedgerRows())->toBe([[9_333_333, 'sub_1']]);
});

it('overlapping trial ending events notify once', function (): void {
    $subscription = trialSubscription();
    $sends = 0;

    Notification::shouldReceive('send')->andReturnUsing(function () use (&$sends, $subscription): void {
        // The second delivery arrives while the first is still sending.
        if (++$sends === 1) {
            postTrialWebhook('customer.subscription.trial_will_end', $subscription)->assertOk();
        }
    });

    postTrialWebhook('customer.subscription.trial_will_end', $subscription)->assertOk();

    expect($sends)->toBe(1);
});

it('a failed trial ending notice is sent on the retry', function (): void {
    $sends = 0;

    Notification::shouldReceive('send')->andReturnUsing(function () use (&$sends): void {
        throw_if(++$sends === 1, RuntimeException::class, 'queue down');
    });

    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription())->assertServerError();
    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription())->assertOk();

    expect($sends)->toBe(2);
});

it('an extended trial is announced again', function (): void {
    Notification::fake();

    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription())->assertOk();
    postTrialWebhook('customer.subscription.trial_will_end', [...trialSubscription(), 'trial_end' => now()->addDays(20)->getTimestamp()])->assertOk();

    Notification::assertSentToTimes($this->owner, TrialEndingNotification::class, 2);
});

it('the trial ending notification is queued', function (): void {
    Queue::fake();

    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription())->assertOk();

    // A worker gets the serialized job and has no organization bound.
    $job = unserialize(serialize(Queue::pushed(SendQueuedNotifications::class)->sole()));

    expect($job->notification)->toBeInstanceOf(TrialEndingNotification::class)
        ->and($job->notification->toMail($this->owner)->subject)->toContain($this->organization->name);
});

it('suspended and inactive owners are not notified', function (): void {
    Notification::fake();
    $suspended = User::factory()->forOrganization($this->organization)->create();
    $inactive = User::factory()->forOrganization($this->organization)->create(['is_active' => false]);
    OrganizationContext::run($this->organization, fn (): int => OrganizationMembership::query()
        ->where('user_id', $suspended->id)
        ->update(['status' => MembershipStatus::Suspended]));

    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription())->assertOk();

    Notification::assertSentToTimes($this->owner, TrialEndingNotification::class, 1);
    Notification::assertNotSentTo([$suspended, $inactive], TrialEndingNotification::class);
});

it('an organization without an owner notifies its earliest active member', function (): void {
    Notification::fake();
    $organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_ownerless']);
    [$inactive, $earliest, $later] = collect([false, true, true])
        ->map(fn (bool $active): User => User::factory()->forOrganization($organization, 'Member')->create(['is_active' => $active]))
        ->all();

    foreach ([[$inactive, 3], [$earliest, 2], [$later, 1]] as [$user, $daysAgo]) {
        DB::table('organization_memberships')->where('user_id', $user->id)->update(['created_at' => now()->subDays($daysAgo)]);
    }

    postTrialWebhook('customer.subscription.trial_will_end', trialSubscription(customer: 'cus_ownerless'))->assertOk();

    Notification::assertSentToTimes($earliest, TrialEndingNotification::class, 1);
    Notification::assertNotSentTo([$inactive, $later], TrialEndingNotification::class);
});

it('a trial ending event with nobody to notify leaves the notice unclaimed', function (): void {
    Notification::fake();
    $this->owner->forceFill(['is_active' => false])->save();
    $subscription = trialSubscription();

    postTrialWebhook('customer.subscription.trial_will_end', $subscription)->assertOk();

    Notification::assertNothingSent();
    expect(Cache::has($this->organization->cacheKey("trial-ending:sub_trial:{$subscription['trial_end']}")))->toBeFalse();
});

it('a trial set to cancel sends no trial ending notice', function (array $cancellation): void {
    Notification::fake();

    postTrialWebhook('customer.subscription.trial_will_end', [...trialSubscription(), ...$cancellation])->assertOk();

    Notification::assertNothingSent();
    expect(Activity::withoutOrganizationScope()->where('event', 'billing_event')->count())->toBe(1);
})->with([
    'at period end' => [['cancel_at_period_end' => true]],
    'at a date' => [['trial_end' => 1_900_000_000, 'cancel_at' => 1_900_000_000]],
    'before the trial end' => [['trial_end' => 1_900_000_000, 'cancel_at' => 1_899_999_999]],
]);

it('a trial that is cancelled for a later date is still announced', function (array $flags): void {
    Notification::fake();
    $subscription = trialSubscription();

    postTrialWebhook('customer.subscription.trial_will_end', [...$subscription, ...$flags, 'cancel_at' => $subscription['trial_end'] + 1])->assertOk();

    Notification::assertSentToTimes($this->owner, TrialEndingNotification::class, 1);
})->with([
    'a date alone' => [[]],
    'a date with the period-end flag' => [['cancel_at_period_end' => true]],
]);

it('a canceled subscription with a future trial end gives the default plan', function (): void {
    Subscription::factory()->canceled()->withPrice('price_pro_m')->create([
        'organization_id' => $this->organization->id,
        'trial_ends_at' => now()->addDays(10),
    ]);

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free');

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('summary.onTrial', false)
            ->where('summary.trialEndsAt', null));
});

it('a subscription on its grace period keeps the paid plan', function (): void {
    Subscription::factory()->withPrice('price_pro_m')->create([
        'organization_id' => $this->organization->id,
        'ends_at' => now()->addDays(10),
    ]);

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('pro');
});

it('a plan switch with a zero subtotal still grants', function (): void {
    postTrialWebhook('invoice.payment_succeeded', [
        ...StripePayloads::invoice('cus_trial', 'in_switch', 'price_pro_y', 'subscription_update', proration: false, amount: 2_000),
        'subtotal' => 0,
    ])->assertOk();

    expect(trialLedgerRows())->toBe([[240_000_000, 'in_switch']]);
});

it('the billing page asks once whether the organization ever subscribed', function (): void {
    $queries = function (int $trialPlans): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)
            ->get(route('organization-billing.show'))
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->has('plans', $trialPlans)
                ->where('plans.'.($trialPlans - 1).'.trialEligible', true));
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $queries(1);
    $withOnePlan = $queries(1);

    config()->set('billing.plans.team', [
        ...config()->array('billing.plans.pro'),
        'stripe_prices' => ['monthly' => 'price_team_m', 'yearly' => 'price_team_y'],
    ]);

    expect($queries(2))->toBe($withOnePlan);
});

it('a canceled subscription is not shown as subscribed', function (): void {
    Subscription::factory()->withPrice('price_pro_m')->create([
        'organization_id' => $this->organization->id,
        'stripe_status' => 'canceled',
        'trial_ends_at' => now()->addDays(10),
    ]);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('summary.subscribed', false));
});
