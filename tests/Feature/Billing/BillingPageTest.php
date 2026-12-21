<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Subscription;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('billing.enabled', true);
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);

    $this->organization = Organization::factory()->create(['personal' => false]);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

it('shows the free plan with the plans that can be bought and no price ids', function (): void {
    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('organization-billing/show')
            ->where('summary.plan', 'free')
            ->where('summary.status', null)
            ->where('summary.subscribed', false)
            ->where('summary.seatsUsed', 1)
            ->where('summary.seatsIncluded', 3)
            ->where('summary.seatsMax', 5)
            ->where('plans.0.key', 'pro')
            ->where('plans.0.intervals', ['monthly', 'yearly'])
            ->missing('plans.0.stripePrices'));
});

it('shows a live subscription with its card and a cancellation date', function (): void {
    $this->organization->forceFill(['pm_type' => 'visa', 'pm_last_four' => '4242'])->save();
    $endsAt = now()->addWeek();
    Subscription::factory()->withPrice('price_pro_m')->create([
        'organization_id' => $this->organization->id,
        'ends_at' => $endsAt,
    ]);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('summary.plan', 'pro')
            ->where('summary.status', 'active')
            ->where('summary.cardBrand', 'visa')
            ->where('summary.cardLastFour', '4242')
            ->where('summary.onGracePeriod', true)
            ->where('summary.subscribed', true)
            ->where('summary.endsAt', $endsAt->toIso8601String()));
});

it('flags a past due subscription', function (): void {
    Subscription::factory()->withPrice('price_pro_m')->pastDue()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('summary.pastDue', true)
            ->where('summary.onGracePeriod', false));
});

it('answers 404 while billing is off', function (): void {
    config()->set('billing.enabled', false);

    $this->actingAs($this->owner)->get(route('organization-billing.show'))->assertNotFound();
});

it('answers 404 for a personal organization', function (): void {
    $this->organization->forceFill(['personal' => true])->save();

    $this->actingAs($this->owner)->get(route('organization-billing.show'))->assertNotFound();
});

it('keeps the page behind billing.manage', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->get(route('organization-billing.show'))->assertForbidden();
});

it('tells the settings navigation whether billing applies', function (): void {
    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('organization.billing_enabled', true));

    config()->set('billing.enabled', false);

    $this->actingAs($this->owner)
        ->get(route('organization.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('organization.billing_enabled', false));
});

it('offers the portal, not a second checkout, for every open subscription', function (string $status, bool $open): void {
    Subscription::factory()->withPrice('price_pro_m')->create(['organization_id' => $this->organization->id, 'stripe_status' => $status]);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('summary.hasOpenSubscription', $open));
})->with([
    'active' => ['active', true],
    'past_due' => ['past_due', true],
    'unpaid' => ['unpaid', true],
    'incomplete' => ['incomplete', true],
    'canceled' => ['canceled', false],
    'incomplete_expired' => ['incomplete_expired', false],
]);

it('counts seats like the seat guard: inactive users are free, a pending invitation takes one', function (): void {
    User::factory()->forOrganization($this->organization, 'Member')->create(['is_active' => false]);
    OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'expires_at' => now()->addDay()]);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('summary.seatsUsed', 2));
});
