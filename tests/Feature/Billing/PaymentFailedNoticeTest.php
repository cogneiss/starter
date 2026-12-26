<?php

declare(strict_types=1);

use App\Enums\MembershipStatus;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Notifications\PaymentFailedNotification;
use App\Support\OrganizationContext;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Illuminate\Testing\TestResponse;
use Tests\Support\StripePayloads;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'cashier.webhook.secret' => StripePayloads::SECRET,
        'cashier.webhook.tolerance' => 300,
    ]);

    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_failed']);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function failedInvoice(array $extra = [], string $id = 'in_failed_1', string $customer = 'cus_failed'): array
{
    return [...StripePayloads::invoice($customer, $id), ...$extra];
}

/**
 * @param  array<string, mixed>  $object
 */
function postPaymentFailed(array $object): TestResponse
{
    $event = StripePayloads::event('invoice.payment_failed', $object);

    return test()->call(
        'POST',
        route('billing.webhook'),
        server: collect(StripePayloads::headers($event))->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])->all(),
        content: json_encode($event, JSON_THROW_ON_ERROR),
    );
}

it('a failed payment notifies every active owner', function (): void {
    Notification::fake();
    $second = User::factory()->forOrganization($this->organization)->create();
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();
    $outsider = User::factory()->forOrganization(Organization::factory()->create())->create();
    $next = now()->addDays(3)->getTimestamp();

    postPaymentFailed(failedInvoice(['next_payment_attempt' => $next]))->assertOk();

    Notification::assertSentToTimes($this->owner, PaymentFailedNotification::class, 1);
    Notification::assertSentToTimes($second, PaymentFailedNotification::class, 1);
    Notification::assertNotSentTo([$member, $outsider], PaymentFailedNotification::class);
    Notification::assertSentTo($this->owner, PaymentFailedNotification::class, function (PaymentFailedNotification $notification, array $channels) use ($next): bool {
        $mail = $notification->toMail($this->owner);
        $row = $notification->toDatabase($this->owner);

        return $channels === ['mail', 'database']
            && str_contains($mail->subject, $this->organization->name)
            && $mail->actionUrl === route('organization-billing.show')
            && in_array(__('ui.billing.payment_failed.next_attempt', ['date' => now()->setTimestamp($next)->toFormattedDateString()]), $mail->introLines, true)
            && $row['url'] === route('organization-billing.show')
            && str_contains($row['title'], $this->organization->name);
    });
});

it('a failed payment without a next attempt omits the date line', function (): void {
    Notification::fake();

    postPaymentFailed(failedInvoice(['next_payment_attempt' => null]))->assertOk();

    Notification::assertSentTo($this->owner, PaymentFailedNotification::class, fn (PaymentFailedNotification $notification): bool => count($notification->toMail($this->owner)->introLines) === 1);
});

it('a second event for the same invoice sends nothing, and another invoice sends again', function (): void {
    Notification::fake();

    postPaymentFailed(failedInvoice())->assertOk();
    postPaymentFailed(failedInvoice())->assertOk();

    Notification::assertSentToTimes($this->owner, PaymentFailedNotification::class, 1);

    postPaymentFailed(failedInvoice(id: 'in_failed_2'))->assertOk();

    Notification::assertSentToTimes($this->owner, PaymentFailedNotification::class, 2);
});

it('the claim lasts 90 days under the organization key', function (): void {
    Notification::fake();

    postPaymentFailed(failedInvoice())->assertOk();

    $key = $this->organization->cacheKey('payment-failed:in_failed_1');

    expect(Cache::has($key))->toBeTrue();

    $this->travel(89)->days();
    expect(Cache::has($key))->toBeTrue();

    $this->travel(2)->days();
    expect(Cache::has($key))->toBeFalse();
});

it('a first checkout payment sends nothing', function (array $extra): void {
    Notification::fake();

    postPaymentFailed(failedInvoice($extra))->assertOk();

    Notification::assertNothingSent();
})->with([
    'subscription_create' => [['billing_reason' => 'subscription_create']],
    'on-session checkout' => [['parent' => ['subscription_details' => ['metadata' => ['is_on_session_checkout' => 'true']]]]],
]);

it('an invoice without an id, an unknown customer and an archived organization send nothing', function (): void {
    Notification::fake();
    $archived = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_archived']);
    User::factory()->forOrganization($archived)->create();
    $archived->delete();

    postPaymentFailed([...failedInvoice(), 'id' => null])->assertOk();
    postPaymentFailed(failedInvoice(customer: 'cus_unknown'))->assertOk();
    postPaymentFailed(failedInvoice(customer: 'cus_archived'))->assertOk();

    Notification::assertNothingSent();
});

it('a switched-off mail channel leaves the in-app notice', function (): void {
    Notification::fake();
    $this->owner->forceFill(['notification_preferences' => ['payment_failed_notification' => ['mail' => false, 'database' => true]]])->save();

    postPaymentFailed(failedInvoice())->assertOk();

    Notification::assertSentTo($this->owner, PaymentFailedNotification::class, fn (PaymentFailedNotification $notification, array $channels): bool => $channels === ['database']);
});

it('both channels off sends nothing', function (): void {
    Notification::fake();
    $this->owner->forceFill(['notification_preferences' => ['payment_failed_notification' => ['mail' => false, 'database' => false]]])->save();

    postPaymentFailed(failedInvoice())->assertOk();

    Notification::assertNothingSent();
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

    postPaymentFailed(failedInvoice(customer: 'cus_ownerless'))->assertOk();

    Notification::assertSentToTimes($earliest, PaymentFailedNotification::class, 1);
    Notification::assertNotSentTo([$inactive, $later], PaymentFailedNotification::class);
});

it('a deactivated or suspended owner gets nothing, and nobody left leaves the claim free', function (): void {
    Notification::fake();
    $suspended = User::factory()->forOrganization($this->organization)->create();
    $inactive = User::factory()->forOrganization($this->organization)->create(['is_active' => false]);
    OrganizationContext::run($this->organization, fn (): int => OrganizationMembership::query()
        ->where('user_id', $suspended->id)
        ->update(['status' => MembershipStatus::Suspended]));

    postPaymentFailed(failedInvoice())->assertOk();

    Notification::assertSentToTimes($this->owner, PaymentFailedNotification::class, 1);
    Notification::assertNotSentTo([$suspended, $inactive], PaymentFailedNotification::class);

    $this->owner->forceFill(['is_active' => false])->save();
    Notification::fake();

    postPaymentFailed(failedInvoice(id: 'in_failed_9'))->assertOk();

    Notification::assertNothingSent();
    expect(Cache::has($this->organization->cacheKey('payment-failed:in_failed_9')))->toBeFalse();
});

it('a Stripe retry of the same event or the same invoice sends once', function (): void {
    Notification::fake();
    $event = StripePayloads::event('invoice.payment_failed', failedInvoice(), 'evt_same');
    $server = collect(StripePayloads::headers($event))->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])->all();

    foreach ([1, 2] as $attempt) {
        $this->call('POST', route('billing.webhook'), server: $server, content: json_encode($event, JSON_THROW_ON_ERROR))->assertOk();
    }

    Notification::assertSentToTimes($this->owner, PaymentFailedNotification::class, 1);

    postPaymentFailed(failedInvoice())->assertOk();

    Notification::assertSentToTimes($this->owner, PaymentFailedNotification::class, 1);
});

it('a failed send releases the claim, and the retry sends it', function (): void {
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('mail down'));

    $this->withoutExceptionHandling();

    expect(fn (): TestResponse => postPaymentFailed(failedInvoice()))->toThrow(RuntimeException::class, 'mail down');
    expect(Cache::has($this->organization->cacheKey('payment-failed:in_failed_1')))->toBeFalse();

    Notification::swap(new NotificationFake(app(), resolve(Dispatcher::class)));

    postPaymentFailed(failedInvoice())->assertOk();

    Notification::assertSentToTimes($this->owner, PaymentFailedNotification::class, 1);
});

it('billing off or an exempt personal organization sends nothing', function (): void {
    Notification::fake();
    $personal = Organization::factory()->create(['personal' => true, 'stripe_id' => 'cus_personal']);
    User::factory()->forOrganization($personal)->create();
    config(['billing.exempt_personal' => true]);

    postPaymentFailed(failedInvoice(customer: 'cus_personal'))->assertOk();

    config(['billing.enabled' => false]);

    postPaymentFailed(failedInvoice(id: 'in_failed_off'))->assertOk();

    Notification::assertNothingSent();
});

it('the in-app row is stored with the organization when the mail goes to a real queue', function (): void {
    config(['queue.default' => 'database']);

    postPaymentFailed(failedInvoice())->assertOk();

    // Only the mail was left on the queue; the database row ran inside the webhook.
    $queued = DB::table('jobs')->get();
    $row = DB::table('notifications')->where('notifiable_id', $this->owner->id)->sole();

    expect($queued->filter(fn (object $job): bool => json_decode($job->payload, true)['displayName'] === PaymentFailedNotification::class))->toHaveCount(1)
        ->and($row->organization_id)->toBe($this->organization->id);
});

it('the notification is queued and carries no Stripe data', function (): void {
    Queue::fake();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->level.$event->message.json_encode($event->context);
    });
    $canary = 'CANARY_card_4242_secret';

    postPaymentFailed(failedInvoice(['hosted_invoice_url' => $canary, 'customer_email' => $canary, 'next_payment_attempt' => now()->addDay()->getTimestamp(), 'last_finalization_error' => ['message' => $canary]]))->assertOk();

    // One job per channel: the mail is queued, and the in-app row is on the sync connection.
    $jobs = Queue::pushed(SendQueuedNotifications::class);

    expect($jobs)->toHaveCount(2)
        ->and($jobs->map(fn (SendQueuedNotifications $job): ?string => $job->connection)->sort()->values()->all())->toBe([null, 'sync']);

    foreach ($jobs as $job) {
        $serialized = serialize($job);

        expect($job->notification)->toBeInstanceOf(PaymentFailedNotification::class)
            ->and($serialized)->not->toContain($canary)
            ->and($serialized)->not->toContain('in_failed_1')
            ->and($serialized)->not->toContain('cus_failed');
    }

    $audit = Activity::query()->withoutGlobalScopes()->where('event', 'billing_event')->get();

    expect($audit)->toHaveCount(1)
        ->and($audit->toJson())->not->toContain($canary)
        ->and(implode("\n", $logged))->not->toContain($canary);
});
