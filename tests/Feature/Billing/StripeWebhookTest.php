<?php

declare(strict_types=1);

use App\Http\Controllers\StripeWebhookController;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Subscription;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Cashier\Events\WebhookReceived;
use Tests\Support\StripePayloads;

beforeEach(function (): void {
    config([
        'cashier.secret' => 'sk_test_offline',
        'cashier.webhook.secret' => StripePayloads::SECRET,
        'cashier.webhook.tolerance' => 300,
    ]);
});

/**
 * @param  array<string, mixed>  $event
 */
function postStripeEvent(array $event, ?array $headers = null): TestResponse
{
    return test()->call(
        'POST',
        route('billing.webhook'),
        server: collect($headers ?? StripePayloads::headers($event))->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])->all(),
        content: json_encode($event, JSON_THROW_ON_ERROR),
    );
}

function customerOrganization(string $customer = 'cus_one'): Organization
{
    return Organization::factory()->create(['stripe_id' => $customer]);
}

function subscriptionsOf(Organization $organization): int
{
    return OrganizationContext::run($organization, fn (): int => Subscription::query()->count());
}

it('rejects an unsigned request', function (): void {
    customerOrganization();
    $event = StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_one'));

    test()->call('POST', route('billing.webhook'), content: json_encode($event, JSON_THROW_ON_ERROR))->assertForbidden();

    expect(Subscription::withoutOrganizationScope()->count())->toBe(0);
});

it('rejects a forged signature and a stale timestamp', function (): void {
    customerOrganization();
    $event = StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_one'));

    postStripeEvent($event, StripePayloads::headers($event, 'whsec_someone_else'))->assertForbidden();
    postStripeEvent($event, StripePayloads::headers($event, timestamp: time() - 3600))->assertForbidden();

    expect(Subscription::withoutOrganizationScope()->count())->toBe(0);
});

it('creates the subscription on the organization that owns the customer', function (): void {
    $organization = customerOrganization();
    $other = customerOrganization('cus_two');
    $event = StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_one'));

    postStripeEvent($event)->assertOk();

    $subscription = OrganizationContext::run($organization, fn (): Subscription => Subscription::query()->firstOrFail());

    expect($subscription->stripe_id)->toBe('sub_test_1')
        ->and($subscription->stripe_price)->toBe('price_pro')
        ->and($subscription->quantity)->toBe(3)
        ->and(subscriptionsOf($other))->toBe(0);
});

it('updates and then cancels the subscription', function (): void {
    $organization = customerOrganization();

    postStripeEvent(StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_one')))->assertOk();
    postStripeEvent(StripePayloads::event('customer.subscription.updated', StripePayloads::subscription('cus_one', price: 'price_team', quantity: 7)))->assertOk();

    $updated = OrganizationContext::run($organization, fn (): Subscription => Subscription::query()->firstOrFail());
    expect($updated->quantity)->toBe(7)->and($updated->stripe_price)->toBe('price_team');

    postStripeEvent(StripePayloads::event('customer.subscription.deleted', StripePayloads::subscription('cus_one')))->assertOk();

    expect($updated->refresh()->ended())->toBeTrue();
});

it('an incomplete expired subscription update returns 200', function (): void {
    $organization = customerOrganization();

    postStripeEvent(StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_one', status: 'incomplete')))->assertOk();
    postStripeEvent(StripePayloads::event('customer.subscription.updated', StripePayloads::subscription('cus_one', status: 'incomplete_expired')))->assertOk();

    expect(subscriptionsOf($organization))->toBe(0);
});

it('ignores a replayed event id', function (): void {
    $organization = customerOrganization();
    $created = StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_one'), 'evt_replay');
    postStripeEvent($created)->assertOk();

    expect(Cache::has('stripe-event:evt_replay'))->toBeTrue();

    $changed = StripePayloads::event('customer.subscription.updated', StripePayloads::subscription('cus_one', quantity: 99), 'evt_replay');
    postStripeEvent($changed)->assertOk();

    $subscription = OrganizationContext::run($organization, fn (): Subscription => Subscription::query()->firstOrFail());

    expect($subscription->quantity)->toBe(3)
        ->and(Activity::withoutOrganizationScope()->where('event', 'billing_event')->count())->toBe(1);
});

it('processes the retry of an event whose first delivery failed', function (): void {
    $organization = customerOrganization();
    $event = StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_one'), 'evt_retry');
    $failures = 1;

    Event::listen(WebhookReceived::class, function () use (&$failures): void {
        throw_if($failures-- > 0, RuntimeException::class, 'handler down');
    });

    $this->withoutExceptionHandling();
    expect(fn (): TestResponse => postStripeEvent($event))->toThrow(RuntimeException::class);
    expect(Cache::has('stripe-event:evt_retry'))->toBeFalse()
        ->and(subscriptionsOf($organization))->toBe(0);

    postStripeEvent($event)->assertOk();

    expect(subscriptionsOf($organization))->toBe(1);
});

it('acknowledges an event for a customer no organization has and writes nothing', function (): void {
    postStripeEvent(StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_unknown')))->assertOk();

    expect(Subscription::withoutOrganizationScope()->count())->toBe(0)
        ->and(Activity::withoutOrganizationScope()->where('event', 'billing_event')->count())->toBe(0);
});

it('finds an archived organization', function (): void {
    $organization = customerOrganization();
    $organization->delete();

    postStripeEvent(StripePayloads::event('customer.subscription.updated', StripePayloads::subscription('cus_one')))->assertOk();

    expect(subscriptionsOf($organization))->toBe(1);
});

it('leaves another organization subscriptions alone', function (): void {
    customerOrganization();
    $theirs = customerOrganization('cus_two');
    $theirSubscription = OrganizationContext::run($theirs, fn (): Subscription => Subscription::factory()->for($theirs)->create(['stripe_id' => 'sub_theirs', 'quantity' => 1]));

    postStripeEvent(StripePayloads::event('customer.subscription.updated', StripePayloads::subscription('cus_one', quantity: 50)))->assertOk();
    postStripeEvent(StripePayloads::event('customer.subscription.deleted', StripePayloads::subscription('cus_one', id: 'sub_theirs')))->assertOk();

    expect($theirSubscription->refresh()->quantity)->toBe(1)
        ->and($theirSubscription->ended())->toBeFalse()
        ->and(subscriptionsOf($theirs))->toBe(1);
});

it('reads the customer from the object id on customer events', function (): void {
    $organization = customerOrganization();

    postStripeEvent(StripePayloads::event('customer.deleted', ['id' => 'cus_one', 'object' => 'customer']))->assertOk();

    expect($organization->refresh()->stripe_id)->toBeNull();
});

it('answers an event type it does not handle', function (): void {
    customerOrganization();

    postStripeEvent(StripePayloads::event('charge.succeeded', ['id' => 'ch_1', 'customer' => 'cus_one']))->assertOk();

    expect(Activity::withoutOrganizationScope()->where('event', 'billing_event')->count())->toBe(0);
});

it('ignores a body that is not an event or has no object', function (): void {
    foreach ([['no' => 'type'], ['id' => 'evt_x', 'type' => 'invoice.payment_failed', 'data' => ['object' => 'nope']]] as $body) {
        postStripeEvent($body)->assertOk();
    }

    expect(Activity::withoutOrganizationScope()->where('event', 'billing_event')->count())->toBe(0);
});

it('ignores a signed body that is not json', function (): void {
    $body = 'not json';
    $timestamp = time();

    test()->call('POST', route('billing.webhook'), server: [
        'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, StripePayloads::SECRET),
    ], content: $body)->assertOk();
});

it('exempts exactly the webhook path from the CSRF check', function (): void {
    $neverVerify = new ReflectionProperty(PreventRequestForgery::class, 'neverVerify');

    expect($neverVerify->getValue())->toBe(['stripe/webhook'])
        ->and(parse_url(route('billing.webhook'), PHP_URL_PATH))->toBe('/stripe/webhook');
});

it('ignores an event whose customer is not an id', function (): void {
    customerOrganization();

    postStripeEvent(StripePayloads::event('customer.subscription.created', ['customer' => ['id' => 'cus_one'], 'id' => 'sub_x']))->assertOk();

    expect(Subscription::withoutOrganizationScope()->count())->toBe(0);
});

it('looks nothing up for a customer id that is not a string', function (): void {
    $controller = new StripeWebhookController();
    $lookup = new ReflectionMethod($controller, 'getUserByStripeId');

    expect($lookup->invoke($controller, null))->toBeNull();
});

it('signed invoice and checkout session webhooks are accepted', function (): void {
    customerOrganization();

    postStripeEvent(StripePayloads::event('invoice.payment_succeeded', StripePayloads::invoice('cus_one')))->assertOk();
    postStripeEvent(StripePayloads::event('checkout.session.completed', StripePayloads::checkoutSession('cus_one')))->assertOk();
});

it('audits a failed invoice payment through the webhook', function (): void {
    $organization = customerOrganization();

    postStripeEvent(StripePayloads::event('invoice.payment_failed', ['id' => 'in_9', 'customer' => 'cus_one', 'status' => 'open']))->assertOk();

    $entry = Activity::withoutOrganizationScope()->where('organization_id', $organization->id)->where('event', 'billing_event')->firstOrFail();

    expect($entry->properties->all()['after']['type'])->toBe('invoice.payment_failed');
});
