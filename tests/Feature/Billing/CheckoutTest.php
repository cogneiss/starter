<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Subscription;
use App\Models\User;
use Tests\Support\FakeBillingGateway;

beforeEach(function (): void {
    config()->set('billing.enabled', true);
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);

    $this->gateway = FakeBillingGateway::bind();
    $this->organization = Organization::factory()->create(['personal' => false]);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

function billingAuditOf(Organization $organization, string $event): ?Activity
{
    return Activity::withoutOrganizationScope()
        ->where('organization_id', $organization->id)
        ->where('event', $event)
        ->first();
}

it('sends the owner to the hosted checkout with one seat per member and audits it', function (): void {
    User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'yearly'])
        ->assertRedirect('https://checkout.test/session');

    expect($this->gateway->calls[0])->toBe(['checkoutUrl', $this->organization->id, ['price_pro_y', 2]]);

    $entry = billingAuditOf($this->organization, 'billing_checkout_started');

    expect($entry->properties['after'])->toBe(['plan' => 'pro', 'interval' => 'yearly', 'quantity' => 2])
        ->and($entry->causer_id)->toBe($this->owner->id)
        ->and(json_encode($entry->properties))->not->toContain('checkout.test');
});

it('uses its own page as the return address whatever the request says', function (): void {
    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), [
            'plan' => 'pro',
            'interval' => 'monthly',
            'success_url' => 'https://evil.test',
            'return_url' => 'https://evil.test',
        ])
        ->assertRedirect();

    expect($this->gateway->returnUrls)->toBe([route('organization-billing.show'), route('organization-billing.show')]);
});

it('refuses a plan or interval it cannot sell', function (array $body, string $field): void {
    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), $body)
        ->assertSessionHasErrors($field);

    expect($this->gateway->calls)->toBe([]);
})->with([
    'unknown plan' => [['plan' => 'gold', 'interval' => 'monthly'], 'plan'],
    'free plan' => [['plan' => 'free', 'interval' => 'monthly'], 'plan'],
    'unknown interval' => [['plan' => 'pro', 'interval' => 'weekly'], 'interval'],
    'missing plan' => [['interval' => 'monthly'], 'plan'],
]);

it('refuses an interval the plan has no price for', function (): void {
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => null]);

    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'yearly'])
        ->assertSessionHasErrors('interval');

    expect($this->gateway->calls)->toBe([]);
});

it('refuses a second subscription', function (): void {
    Subscription::factory()->withPrice('price_pro_m')->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'monthly'])
        ->assertSessionHasErrors('plan');

    expect($this->gateway->calls)->toBe([]);
});

it('refuses a second subscription while the first can still be retried or charged', function (string $status): void {
    Subscription::factory()->withPrice('price_pro_m')->create(['organization_id' => $this->organization->id, 'stripe_status' => $status]);

    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'monthly'])
        ->assertSessionHasErrors('plan');

    expect($this->gateway->calls)->toBe([]);
})->with(['past_due', 'unpaid', 'incomplete', 'trialing']);

it('starts a checkout once the earlier subscription has ended', function (string $status): void {
    Subscription::factory()->withPrice('price_pro_m')->create(['organization_id' => $this->organization->id, 'stripe_status' => $status]);

    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'monthly'])
        ->assertRedirect('https://checkout.test/session');
})->with(['canceled', 'incomplete_expired']);

it('bills active members only and counts a pending invitation toward the plan limit', function (): void {
    User::factory()->forOrganization($this->organization, 'Member')->create(['is_active' => false]);
    User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'monthly'])
        ->assertRedirect('https://checkout.test/session');

    expect($this->gateway->calls[0])->toBe(['checkoutUrl', $this->organization->id, ['price_pro_m', 2]]);

    $this->gateway->calls = [];
    config()->set('billing.plans.pro.max_seats', 2);
    OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'expires_at' => now()->addDay()]);

    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'monthly'])
        ->assertSessionHasErrors('plan');

    expect($this->gateway->calls)->toBe([]);
});

it('refuses a plan with fewer seats than are in use', function (): void {
    config()->set('billing.plans.pro.max_seats', 1);
    User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($this->owner)
        ->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'monthly'])
        ->assertSessionHasErrors('plan');

    expect($this->gateway->calls)->toBe([]);
});

it('opens the customer portal for an organization with a customer and audits it', function (): void {
    $this->organization->forceFill(['stripe_id' => 'cus_one'])->save();

    $this->actingAs($this->owner)
        ->post(route('organization-billing.portal'))
        ->assertRedirect('https://portal.test/session');

    expect($this->gateway->calls[0])->toBe(['portalUrl', $this->organization->id, route('organization-billing.show')])
        ->and(billingAuditOf($this->organization, 'billing_portal_opened'))->not->toBeNull();
});

it('has no portal before there is a customer', function (): void {
    $this->actingAs($this->owner)
        ->post(route('organization-billing.portal'))
        ->assertSessionHasErrors('portal');

    expect($this->gateway->calls)->toBe([]);
});

it('keeps both posts behind billing.manage', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->post(route('organization-billing.checkout'), ['plan' => 'pro', 'interval' => 'monthly'])->assertForbidden();
    $this->actingAs($member)->post(route('organization-billing.portal'))->assertForbidden();

    expect($this->gateway->calls)->toBe([]);
});

it('answers 404 to both posts while billing is off', function (string $route, array $body): void {
    config()->set('billing.enabled', false);

    $this->actingAs($this->owner)->post(route($route), $body)->assertNotFound();

    expect($this->gateway->calls)->toBe([]);
})->with([
    'checkout' => ['organization-billing.checkout', [['plan' => 'pro', 'interval' => 'monthly']][0]],
    'portal' => ['organization-billing.portal', []],
]);
