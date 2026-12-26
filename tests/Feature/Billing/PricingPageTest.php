<?php

declare(strict_types=1);

use App\Billing\PlanCatalog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Lang;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('billing.enabled', true);
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);
    config()->set('billing.plans.pro.amounts', ['monthly' => 12_000_000, 'yearly' => 120_000_000]);
});

it('lists the default and purchasable plans in catalog order', function (): void {
    config()->set('billing.plans.pro.features', ['ai-assist-enabled' => true, 'ai-briefing-enabled' => true]);

    $this->get(route('pricing'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pricing')
            ->has('plans', 2)
            ->where('plans.0.key', 'free')
            ->where('plans.0.monthlyAmountMicros', 0)
            ->where('plans.0.maxSeats', 5)
            ->where('plans.1.key', 'pro')
            ->where('plans.1.intervals', ['monthly', 'yearly'])
            ->where('plans.1.monthlyAmountMicros', 12_000_000)
            ->where('plans.1.yearlyAmountMicros', 120_000_000)
            ->where('plans.1.maxSeats', null)
            ->where('plans.1.features', ['ai-assist-enabled', 'ai-briefing-enabled'])
            ->where('currency', 'USD'));
});

it('hides a plan without prices unless it is the default', function (): void {
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => null, 'yearly' => null]);

    $this->get(route('pricing'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('plans', 1)
            ->where('plans.0.key', 'free'));
});

it('sends a blank amount as null and never as zero', function (): void {
    config()->set('billing.plans.pro.amounts', ['monthly' => '', 'yearly' => null]);

    $this->get(route('pricing'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('plans.1.monthlyAmountMicros', null)
            ->where('plans.1.yearlyAmountMicros', null));
});

it('sends a negative amount as null', function (): void {
    config()->set('billing.plans.pro.amounts', ['monthly' => -1, 'yearly' => 120_000_000]);

    $this->get(route('pricing'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('plans.1.monthlyAmountMicros', null)
            ->where('plans.1.yearlyAmountMicros', 120_000_000));
});

it('never puts a Stripe price id in the response', function (): void {
    $body = (string) $this->get(route('pricing'))->assertOk()->getContent();

    expect($body)->not->toContain('price_pro_m')->not->toContain('price_pro_y')->not->toContain('stripe_prices');
});

it('shows the trial length and the upper-case currency', function (): void {
    config()->set('billing.plans.pro.trial_days', 14);
    config()->set('cashier.currency', 'eur');

    $this->get(route('pricing'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('plans.1.trialDays', 14)
            ->where('currency', 'EUR'));
});

it('falls back to USD when the currency setting is blank', function (): void {
    config()->set('cashier.currency', '');

    $this->get(route('pricing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('currency', 'USD'));
});

it('is a 404 while billing is off, with no link flag and no sitemap entry', function (): void {
    config()->set('billing.enabled', false);

    $this->get(route('pricing'))->assertNotFound();

    $this->get(route('home'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('billing.enabled', false));

    expect((string) $this->get(route('sitemap'))->getContent())->not->toContain('/pricing');
});

it('is linked from the shared props and the sitemap while billing is on', function (): void {
    $this->get(route('pricing'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('billing.enabled', true));

    expect((string) $this->get(route('sitemap'))->getContent())->toContain(route('pricing'));
});

it('is open to a signed-in user too', function (): void {
    $user = User::factory()->forOrganization(Organization::factory()->create(['personal' => false]))->create();

    $this->actingAs($user)->get(route('pricing'))->assertOk();
});

it('has a label in both locales for every feature a plan lists', function (): void {
    $features = collect(resolve(PlanCatalog::class)->all())
        ->flatMap(fn ($plan): array => array_keys($plan->features))
        ->unique();

    foreach (['en', 'nl'] as $locale) {
        foreach ($features as $feature) {
            expect(Lang::hasForLocale("ui.billing.pricing.features.{$feature}", $locale))->toBeTrue("{$locale} lacks {$feature}");
        }
    }
});
