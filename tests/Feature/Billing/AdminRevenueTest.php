<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\RevenueSnapshot;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('billing.enabled', true);
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);
    config()->set('billing.plans.pro.amounts', ['monthly' => 10_000_000, 'yearly' => 100_000_000]);

    $this->admin = User::factory()->superAdmin()->create();
});

function revenueSubscriptions(int $count, array $state = []): void
{
    Subscription::factory()->count($count)->sequence(fn (): array => [
        'organization_id' => Organization::factory()->create(['personal' => false])->id,
    ])->create(['stripe_price' => 'price_pro_m', 'quantity' => 1, ...$state]);
}

it('answers 404 to a non-admin', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.revenue'))->assertNotFound();
});

it('sends a guest to login', function (): void {
    $this->get(route('admin.revenue'))->assertRedirect(route('login'));
});

it('answers 404 to an admin while billing is off', function (): void {
    config()->set('billing.enabled', false);

    $this->actingAs($this->admin)->get(route('admin.revenue'))->assertNotFound();
});

it('is not caught by the admin page route', function (): void {
    expect(route('admin.revenue', absolute: false))->toBe('/admin/revenue');

    $this->actingAs($this->admin)->get('/admin/revenue')->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('admin/revenue'));
});

it('shows the current figures, with an unknown amount counted as unpriced', function (): void {
    revenueSubscriptions(2);
    revenueSubscriptions(1, ['stripe_price' => 'price_gone']);
    revenueSubscriptions(1, ['stripe_status' => 'trialing']);

    $this->actingAs($this->admin)->get(route('admin.revenue'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('revenue.currency', 'USD')
            ->where('revenue.mrrMicros', 20_000_000)
            ->where('revenue.payingSubscriptions', 2)
            ->where('revenue.trialingSubscriptions', 1)
            ->where('revenue.unpricedSubscriptions', 1)
            ->where('revenue.customerChurnRate', null)
            ->where('revenue.revenueChurnRate', null));
});

it('writes one viewed admin activity row for a page view and its deferred request', function (): void {
    $this->actingAs($this->admin)->get(route('admin.revenue'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->loadDeferredProps(fn (AssertableInertia $deferred): AssertableInertia => $deferred->has('daily')));

    expect(Activity::withoutOrganizationScope()->where('description', 'viewed admin revenue for platform')->where('causer_id', $this->admin->id)->count())->toBe(1);
});

it('computes churn over 30 days from the snapshots', function (): void {
    RevenueSnapshot::factory()->create(['captured_on' => today()->subDays(31), 'mrr_micros' => 100_000_000, 'paying_subscriptions' => 10]);
    RevenueSnapshot::factory()->create(['captured_on' => today()->subDays(10), 'mrr_micros' => 90_000_000, 'paying_subscriptions' => 9, 'churned_mrr_micros' => 10_000_000, 'churned_subscriptions' => 1]);
    RevenueSnapshot::factory()->create(['captured_on' => today(), 'mrr_micros' => 80_000_000, 'paying_subscriptions' => 8, 'churned_mrr_micros' => 10_000_000, 'churned_subscriptions' => 1]);

    $this->actingAs($this->admin)->get(route('admin.revenue'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('revenue.customerChurnRate', 0.2)
            ->where('revenue.revenueChurnRate', 0.2));
});

it('reads churn as unknown when its starting snapshot is more than 45 days old', function (): void {
    RevenueSnapshot::factory()->create(['captured_on' => today()->subDays(46), 'mrr_micros' => 100_000_000, 'paying_subscriptions' => 10, 'churned_subscriptions' => 5]);
    RevenueSnapshot::factory()->create(['captured_on' => today(), 'mrr_micros' => 50_000_000, 'paying_subscriptions' => 5, 'churned_subscriptions' => 5, 'churned_mrr_micros' => 50_000_000]);

    $this->actingAs($this->admin)->get(route('admin.revenue'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('revenue.customerChurnRate', null)
            ->where('revenue.revenueChurnRate', null));
});

it('leaves churn unknown when the window start has no subscribers or revenue', function (): void {
    RevenueSnapshot::factory()->create(['captured_on' => today()->subDays(30), 'mrr_micros' => 0, 'paying_subscriptions' => 0]);

    $this->actingAs($this->admin)->get(route('admin.revenue'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('revenue.customerChurnRate', null)
            ->where('revenue.revenueChurnRate', null));
});

it('defers the daily and monthly series and groups the movement by month', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 15));

    RevenueSnapshot::factory()->create(['captured_on' => '2026-11-29', 'mrr_micros' => 10_000_000, 'new_mrr_micros' => 4_000_000]);
    RevenueSnapshot::factory()->create(['captured_on' => '2026-12-01', 'mrr_micros' => 15_000_000, 'new_mrr_micros' => 5_000_000, 'churned_mrr_micros' => 1_000_000]);
    RevenueSnapshot::factory()->create(['captured_on' => '2026-12-02', 'mrr_micros' => 20_000_000, 'expansion_mrr_micros' => 6_000_000, 'contraction_mrr_micros' => 2_000_000, 'churned_mrr_micros' => 1_000_000]);

    $this->actingAs($this->admin)->get(route('admin.revenue'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->missing('daily')
            ->missing('monthly')
            ->loadDeferredProps(fn (AssertableInertia $deferred): AssertableInertia => $deferred
                ->has('daily', 3)
                ->where('daily.0.label', '2026-11-29')
                ->where('daily.2.mrrMicros', 20_000_000)
                ->has('monthly', 2)
                ->where('monthly.0.label', '2026-11')
                ->where('monthly.1.label', '2026-12')
                ->where('monthly.1.mrrMicros', 20_000_000)
                ->where('monthly.1.newMicros', 5_000_000)
                ->where('monthly.1.expansionMicros', 6_000_000)
                ->where('monthly.1.contractionMicros', 2_000_000)
                ->where('monthly.1.churnedMicros', 2_000_000)));
});

it('sends empty series when there are no snapshots', function (): void {
    $this->actingAs($this->admin)->get(route('admin.revenue'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->loadDeferredProps(fn (AssertableInertia $deferred): AssertableInertia => $deferred
                ->where('daily', [])
                ->where('monthly', [])));
});

it('does not grow its query count from 5 to 50 subscriptions', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get(route('admin.revenue'))->assertOk();

        return count(DB::getQueryLog());
    };

    revenueSubscriptions(5);
    $count();
    $few = $count();
    revenueSubscriptions(45);

    expect($count())->toBe($few);
});

it('reads past a chunk boundary and never loads canceled subscriptions', function (): void {
    $organization = Organization::factory()->create(['personal' => false]);
    Subscription::factory()->count(205)->create(['organization_id' => $organization->id, 'stripe_price' => 'price_pro_m', 'quantity' => 1]);
    Subscription::factory()->count(300)->canceled()->create(['organization_id' => $organization->id, 'stripe_price' => 'price_pro_m', 'quantity' => 1]);

    DB::enableQueryLog();
    $this->actingAs($this->admin)->get(route('admin.revenue'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('revenue.mrrMicros', 205 * 10_000_000)
            ->where('revenue.payingSubscriptions', 205));

    $subscriptionQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'from "subscriptions"'))->count();

    // Two chunks of 200 and the empty probe; 500 rows would need three more.
    expect($subscriptionQueries)->toBeLessThanOrEqual(3);
});
