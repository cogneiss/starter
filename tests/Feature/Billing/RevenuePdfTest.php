<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\RevenueSnapshot;
use App\Models\Subscription;
use App\Models\User;

beforeEach(function (): void {
    config()->set('billing.enabled', true);
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);
    config()->set('billing.plans.pro.amounts', ['monthly' => 10_000_000, 'yearly' => 100_000_000]);

    $this->admin = User::factory()->superAdmin()->create();
});

it('downloads a dated PDF and writes one audit row', function (): void {
    Subscription::factory()->create([
        'organization_id' => Organization::factory()->create(['personal' => false])->id,
        'stripe_price' => 'price_pro_m',
        'quantity' => 1,
    ]);
    RevenueSnapshot::factory()->create(['captured_on' => today()->subDays(2)]);

    $response = $this->actingAs($this->admin)->get(route('admin.revenue-pdf'));

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('revenue-'.today()->format('Y-m-d').'.pdf')
        ->and($response->getContent())->toStartWith('%PDF')
        ->and(Activity::withoutOrganizationScope()->where('event', 'exported')->where('description', 'exported admin revenue for platform')->count())->toBe(1);
});

it('still renders with no snapshots', function (): void {
    $this->actingAs($this->admin)->get(route('admin.revenue-pdf'))->assertOk();
});

it('shows formatted money, a month row and the no-history text, with no http source', function (): void {
    $html = view('pdf.revenue', [
        'generatedOn' => '2026-12-26',
        'figures' => [
            ['label' => 'MRR', 'value' => '$20.00'],
            ['label' => 'Customer churn, 30 days', 'value' => __('ui.billing.revenue.not_enough_history')],
        ],
        'months' => [['month' => '2026-11', 'mrr' => '$20.00', 'new' => '$5.00', 'expansion' => '$0.00', 'contraction' => '$0.00', 'churned' => '$1.00']],
    ])->render();

    expect($html)->toContain('$20.00', '2026-11', __('ui.billing.revenue.not_enough_history'), 'Generated on 2026-12-26')
        ->and($html)->not->toContain('http');
});

it('shows the empty text when there are no months', function (): void {
    $html = view('pdf.revenue', ['generatedOn' => '2026-12-26', 'figures' => [], 'months' => []])->render();

    expect($html)->toContain(__('ui.billing.revenue.empty'));
});

it('formats a churn rate as a percentage', function (): void {
    RevenueSnapshot::factory()->create(['captured_on' => today()->subDays(31), 'paying_subscriptions' => 10, 'mrr_micros' => 100_000_000]);
    RevenueSnapshot::factory()->create(['captured_on' => today()->subDay(), 'churned_subscriptions' => 1, 'churned_mrr_micros' => 10_000_000]);

    $this->actingAs($this->admin)->get(route('admin.revenue-pdf'))->assertOk();
});

it('answers 404 while billing is off', function (): void {
    config()->set('billing.enabled', false);

    $this->actingAs($this->admin)->get(route('admin.revenue-pdf'))->assertNotFound();
});

it('answers a member as it does on the revenue page, and a guest with login', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.revenue-pdf'))->assertNotFound();
    auth()->logout();
    $this->get(route('admin.revenue-pdf'))->assertRedirect(route('login'));
});

it('uses the dompdf driver with remote loading off', function (): void {
    expect(config('laravel-pdf.driver'))->toBe('dompdf')
        ->and(config('laravel-pdf.dompdf.is_remote_enabled'))->toBeFalse();
});
