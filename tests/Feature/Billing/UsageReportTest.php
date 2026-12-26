<?php

declare(strict_types=1);

use App\Actions\ReportOrganizationUsage;
use App\Billing\BillingGateway;
use App\Billing\CashierBillingGateway;
use App\Models\ApiRequestLog;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\UsageReport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Tests\Support\FakeBillingGateway;
use Tests\Support\FakeStripeHttpClient;

beforeEach(function (): void {
    Date::setTestNow('2026-12-27 12:30:00');

    config([
        'billing.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'billing.plans.pro.stripe_prices' => ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y'],
        'billing.plans.pro.metered_prices' => ['api_requests' => ['monthly' => 'price_use_m', 'yearly' => 'price_use_y']],
        'billing.meters.api_requests.event_name' => 'api_requests',
    ]);

    $this->gateway = FakeBillingGateway::bind();
    $this->organization = meteredOrganization('2026-12-27 09:00:00');
});

function meteredOrganization(string $subscribedAt, array $subscription = [], string $price = 'price_use_m', ?string $itemAt = null): Organization
{
    $organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_'.str()->random(8)]);
    $created = Subscription::factory()->create([
        'organization_id' => $organization->id,
        'created_at' => $subscribedAt,
        ...$subscription,
    ]);
    SubscriptionItem::factory()->for($created, 'subscription')->create(['stripe_price' => 'price_pro_m', 'quantity' => 1, 'created_at' => $subscribedAt]);
    SubscriptionItem::factory()->for($created, 'subscription')->create(['stripe_price' => $price, 'quantity' => null, 'created_at' => $itemAt ?? $subscribedAt]);

    return $organization;
}

function requestAt(Organization $organization, string $at, int $status = 200): void
{
    ApiRequestLog::factory()->create(['organization_id' => $organization->id, 'created_at' => $at, 'status' => $status]);
}

/**
 * @return list<UsageReport>
 */
function reportsOf(Organization $organization): array
{
    return UsageReport::withoutOrganizationScope()->where('organization_id', $organization->id)->oldest('window_start')->get()->all();
}

function runUsage(Organization $organization, ?string $at = null): int
{
    if ($at !== null) {
        Date::setTestNow($at);
    }

    return resolve(ReportOrganizationUsage::class)->handle($organization);
}

it('reports exactly the billable requests of the covered time', function (): void {
    requestAt($this->organization, '2026-12-27 08:59:59');
    requestAt($this->organization, '2026-12-27 09:00:00');
    requestAt($this->organization, '2026-12-27 10:00:00', 404);
    requestAt($this->organization, '2026-12-27 10:01:00', 402);
    requestAt($this->organization, '2026-12-27 10:02:00', 429);
    requestAt($this->organization, '2026-12-27 10:03:00', 500);
    requestAt($this->organization, '2026-12-27 10:04:00', 503);
    requestAt($this->organization, '2026-12-27 11:59:59');
    requestAt($this->organization, '2026-12-27 12:00:00');
    requestAt(Organization::factory()->create(), '2026-12-27 10:00:00');

    expect(runUsage($this->organization))->toBe(0);

    [$report] = reportsOf($this->organization);

    expect(reportsOf($this->organization))->toHaveCount(1)
        ->and($report->quantity)->toBe(3)
        ->and($report->window_start->toDateTimeString())->toBe('2026-12-27 09:00:00')
        ->and($report->window_end->toDateTimeString())->toBe('2026-12-27 12:00:00')
        ->and($report->reported_at)->not->toBeNull()
        ->and($this->gateway->usage)->toBe([[
            'eventName' => 'api_requests',
            'quantity' => 3,
            'identifier' => $report->id,
            'at' => '2026-12-27T11:59:59+00:00',
        ]]);
});

it('counts an instant once across two windows', function (): void {
    requestAt($this->organization, '2026-12-27 11:59:59');
    requestAt($this->organization, '2026-12-27 12:00:00');

    runUsage($this->organization);
    runUsage($this->organization, '2026-12-27 13:30:00');
    runUsage($this->organization, '2026-12-27 14:30:00');

    expect(array_map(fn (UsageReport $report): int => $report->quantity, reportsOf($this->organization)))->toBe([1, 1])
        ->and(array_sum(array_column($this->gateway->usage, 'quantity')))->toBe(2);
});

it('writes nothing for a window without usage, and sends no call', function (): void {
    requestAt($this->organization, '2026-12-27 10:00:00', 500);

    expect(runUsage($this->organization))->toBe(0)
        ->and(reportsOf($this->organization))->toBe([])
        ->and($this->gateway->usage)->toBe([]);
});

it('never reports the hour in progress', function (): void {
    requestAt($this->organization, '2026-12-27 12:10:00');

    runUsage($this->organization);

    expect(reportsOf($this->organization))->toBe([]);
});

it('retries an unconfirmed report with the same identifier and quantity', function (): void {
    requestAt($this->organization, '2026-12-27 10:00:00');
    requestAt($this->organization, '2026-12-27 10:30:00');
    $this->gateway->failAfterSend = true;

    expect(fn (): int => runUsage($this->organization))->toThrow(RuntimeException::class);

    [$sent] = reportsOf($this->organization);
    $attempted = $sent->attempted_at;

    expect($sent->reported_at)->toBeNull()->and($attempted)->not->toBeNull();

    $this->gateway->failAfterSend = false;
    requestAt($this->organization, '2026-12-27 12:40:00');

    expect(runUsage($this->organization, '2026-12-27 13:30:00'))->toBe(0);

    $reports = reportsOf($this->organization);

    expect($this->gateway->usage[0]['identifier'])->toBe($this->gateway->usage[1]['identifier'])
        ->and($this->gateway->usage[1]['quantity'])->toBe(2)
        ->and($this->gateway->usage[0]['at'])->toBe($this->gateway->usage[1]['at'])
        ->and($reports[0]->reported_at)->not->toBeNull()
        ->and($reports[0]->attempted_at->equalTo($attempted))->toBeTrue()
        ->and($reports)->toHaveCount(2)
        ->and($reports[1]->quantity)->toBe(1);
});

it('never resends an attempt older than 23 hours, fails that run once and goes on', function (): void {
    Exceptions::fake();
    requestAt($this->organization, '2026-12-27 10:00:00');
    $this->gateway->failAfterSend = true;
    expect(fn (): int => runUsage($this->organization))->toThrow(RuntimeException::class);
    $this->gateway->failAfterSend = false;
    $sends = count($this->gateway->usage);
    requestAt($this->organization, '2026-12-28 12:10:00');

    expect(runUsage($this->organization, '2026-12-28 13:30:00'))->toBe(1);

    [$old, $next] = reportsOf($this->organization);

    expect($this->gateway->usage)->toHaveCount($sends + 1)
        ->and($old->abandoned_at)->not->toBeNull()
        ->and($old->reported_at)->toBeNull()
        ->and($next->quantity)->toBe(1)
        ->and($next->reported_at)->not->toBeNull();
    Exceptions::assertReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), $old->id));

    expect(runUsage($this->organization, '2026-12-28 14:30:00'))->toBe(0)
        ->and($this->gateway->usage)->toHaveCount($sends + 1);
});

it('still resends just inside the 23 hours', function (): void {
    requestAt($this->organization, '2026-12-27 10:00:00');
    $this->gateway->failAfterSend = true;
    expect(fn (): int => runUsage($this->organization))->toThrow(RuntimeException::class);
    $this->gateway->failAfterSend = false;

    expect(runUsage($this->organization, '2026-12-28 11:29:00'))->toBe(0)
        ->and($this->gateway->usage)->toHaveCount(2);
});

it('reports no usage made during a trial, and starts at its end', function (): void {
    $trial = meteredOrganization('2026-12-20 00:00:00', ['trial_ends_at' => '2026-12-27 11:30:00']);
    requestAt($trial, '2026-12-25 10:00:00');
    requestAt($trial, '2026-12-27 11:00:00');
    requestAt($trial, '2026-12-27 11:45:00');

    runUsage($trial);

    [$report] = reportsOf($trial);

    expect($report->quantity)->toBe(1)
        ->and($report->window_start->toDateTimeString())->toBe('2026-12-27 11:30:00');

    $running = meteredOrganization('2026-12-20 00:00:00', ['trial_ends_at' => '2026-12-28 00:00:00']);
    requestAt($running, '2026-12-27 10:00:00');
    runUsage($running);

    expect(reportsOf($running))->toBe([]);
});

it('reports for past due, archived organizations, and skips the rest', function (): void {
    $pastDue = meteredOrganization('2026-12-27 09:00:00', ['stripe_status' => 'past_due']);
    $archived = meteredOrganization('2026-12-27 09:00:00');
    $archived->delete();

    $canceled = meteredOrganization('2026-12-27 09:00:00', ['stripe_status' => 'canceled']);
    $trialing = meteredOrganization('2026-12-27 09:00:00', ['stripe_status' => 'trialing']);
    $plain = meteredOrganization('2026-12-27 09:00:00', price: 'price_other');
    $yearly = meteredOrganization('2026-12-27 09:00:00', price: 'price_use_y');
    $noCustomer = meteredOrganization('2026-12-27 09:00:00');
    $noCustomer->forceFill(['stripe_id' => null])->save();
    $unsubscribed = Organization::factory()->create(['stripe_id' => 'cus_none']);

    foreach ([$pastDue, $archived, $canceled, $trialing, $plain, $yearly, $noCustomer, $unsubscribed] as $organization) {
        requestAt($organization, '2026-12-27 10:00:00');
        runUsage($organization);
    }

    expect(array_map(fn (Organization $organization): int => count(reportsOf($organization)), [$pastDue, $archived, $canceled, $trialing, $plain, $yearly, $noCustomer, $unsubscribed]))
        ->toBe([1, 1, 0, 0, 0, 1, 0, 0]);
});

it('does nothing while billing is off or the meter has no event name', function (): void {
    requestAt($this->organization, '2026-12-27 10:00:00');
    config(['billing.enabled' => false]);
    runUsage($this->organization);
    config(['billing.enabled' => true, 'billing.meters.api_requests.event_name' => null]);
    runUsage($this->organization);

    expect(reportsOf($this->organization))->toBe([])->and($this->gateway->usage)->toBe([]);
});

it('refuses a meter source that is not a usage meter', function (): void {
    requestAt($this->organization, '2026-12-27 10:00:00');
    config(['billing.meters.api_requests.source' => stdClass::class]);

    expect(fn (): int => runUsage($this->organization))->toThrow(RuntimeException::class, 'must implement UsageMeter');
});

it('runs from the command for every subscribed organization and survives one failure', function (): void {
    Exceptions::fake();
    $other = meteredOrganization('2026-12-27 09:00:00');
    $archived = meteredOrganization('2026-12-27 09:00:00');
    $archived->delete();
    requestAt($this->organization, '2026-12-27 10:00:00');
    requestAt($other, '2026-12-27 10:00:00');
    requestAt($archived, '2026-12-27 10:00:00');
    $this->gateway->failAfterSend = true;

    $this->artisan('billing:report-usage')->expectsOutputToContain('Checked 3 organization(s); 3 failed; 0 need attention.')->assertFailed();

    expect($this->gateway->usage)->toHaveCount(3);
    Exceptions::assertReportedCount(3);

    $this->gateway->failAfterSend = false;
    Date::setTestNow('2026-12-27 13:30:00');

    $this->artisan('billing:report-usage')->expectsOutputToContain('Checked 3 organization(s); 0 failed; 0 need attention.')->assertSuccessful();

    expect($this->gateway->usage)->toHaveCount(6);
});

it('fails the command run once when a report was abandoned', function (): void {
    Exceptions::fake();
    requestAt($this->organization, '2026-12-27 10:00:00');
    $this->gateway->failAfterSend = true;
    $this->artisan('billing:report-usage')->assertFailed();
    $this->gateway->failAfterSend = false;
    Date::setTestNow('2026-12-28 13:30:00');

    $this->artisan('billing:report-usage')->expectsOutputToContain('0 failed; 1 need attention')->assertFailed();
    $this->artisan('billing:report-usage')->assertSuccessful();
});

it('says so when billing is off', function (): void {
    config(['billing.enabled' => false]);

    $this->artisan('billing:report-usage')->expectsOutputToContain('not enabled')->assertSuccessful();
});

it('is scheduled hourly at minute 5 without overlapping', function (): void {
    $event = collect(resolve(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'billing:report-usage'));

    expect($event->expression)->toBe('5 * * * *')->and($event->withoutOverlapping)->toBeTrue();
});

it('reports when only the monthly usage price is set', function (): void {
    config(['billing.plans.pro.metered_prices' => ['api_requests' => ['monthly' => 'price_use_m', 'yearly' => null]]]);
    requestAt($this->organization, '2026-12-27 10:00:00');

    runUsage($this->organization);

    expect(reportsOf($this->organization))->toHaveCount(1);
});

it('bills nothing from before the usage item was added', function (): void {
    $late = meteredOrganization('2026-12-01 00:00:00', itemAt: '2026-12-27 10:00:00');
    requestAt($late, '2026-12-20 10:00:00');
    requestAt($late, '2026-12-27 09:59:59');
    requestAt($late, '2026-12-27 10:30:00');
    requestAt($late, '2026-12-27 11:30:00');

    runUsage($late);

    [$report] = reportsOf($late);

    expect($report->quantity)->toBe(2)->and($report->window_start->toDateTimeString())->toBe('2026-12-27 10:00:00');
});

it('settles a half-sent report even after the subscription, the item or the event name is gone', function (string $change): void {
    requestAt($this->organization, '2026-12-27 10:00:00');
    $this->gateway->failAfterSend = true;
    expect(fn (): int => runUsage($this->organization))->toThrow(RuntimeException::class);
    $this->gateway->failAfterSend = false;

    match ($change) {
        'canceled' => Subscription::withoutOrganizationScope()->update(['stripe_status' => 'canceled']),
        'item removed' => SubscriptionItem::query()->where('stripe_price', 'price_use_m')->delete(),
    };

    expect(runUsage($this->organization, '2026-12-27 13:30:00'))->toBe(0)
        ->and(reportsOf($this->organization)[0]->reported_at)->not->toBeNull()
        ->and($this->gateway->usage)->toHaveCount(2);
})->with(['canceled', 'item removed']);

it('cannot send without an event name, but still gives up on a report that aged out', function (): void {
    Exceptions::fake();
    requestAt($this->organization, '2026-12-27 10:00:00');
    $this->gateway->failAfterSend = true;
    expect(fn (): int => runUsage($this->organization))->toThrow(RuntimeException::class);
    $this->gateway->failAfterSend = false;
    config(['billing.meters.api_requests.event_name' => null]);

    expect(runUsage($this->organization, '2026-12-27 20:00:00'))->toBe(0)
        ->and($this->gateway->usage)->toHaveCount(1)
        ->and(reportsOf($this->organization)[0]->abandoned_at)->toBeNull()
        ->and(runUsage($this->organization, '2026-12-28 13:30:00'))->toBe(1)
        ->and(reportsOf($this->organization)[0]->abandoned_at)->not->toBeNull();
});

it('takes the retry of an event Stripe already has as sent', function (): void {
    $stripe = FakeStripeHttpClient::install();
    app()->instance(BillingGateway::class, new CashierBillingGateway());
    requestAt($this->organization, '2026-12-27 10:00:00');

    runUsage($this->organization);
    [$report] = reportsOf($this->organization);
    $report->forceFill(['reported_at' => null])->save();

    expect(runUsage($this->organization, '2026-12-27 13:30:00'))->toBe(0)
        ->and(reportsOf($this->organization)[0]->reported_at)->not->toBeNull()
        ->and(collect($stripe->requests)->where(1, '/v2/billing/meter_events')->pluck(2)->pluck('identifier')->unique()->all())->toBe([$report->id]);

    FakeStripeHttpClient::uninstall();
});

it('raises a usage item that no configured price explains, and fails the command', function (): void {
    Log::spy();
    $rotated = meteredOrganization('2026-12-27 09:00:00', ['stripe_id' => 'sub_rotated'], 'price_use_old');

    expect(runUsage($rotated))->toBe(1);

    Log::shouldHaveReceived('warning')->once()->with('Subscription has a usage item no configured price explains', ['subscription' => 'sub_rotated', 'items' => 1]);

    $this->artisan('billing:report-usage')->expectsOutputToContain('0 failed; 1 need attention')->assertFailed();
});

it('ignores unknown items while no meter is switched on', function (): void {
    config(['billing.meters.api_requests.event_name' => null]);
    $rotated = meteredOrganization('2026-12-27 09:00:00', price: 'price_use_old');

    expect(runUsage($rotated))->toBe(0);
});
