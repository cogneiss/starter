<?php

declare(strict_types=1);

use App\Billing\StripeSeatSync;
use App\Contracts\NullSeatSync;
use App\Contracts\SeatSync;
use App\Enums\MembershipStatus;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\User;
use Tests\Support\FakeBillingGateway;

beforeEach(function (): void {
    config(['billing.enabled' => true]);
    $this->gateway = FakeBillingGateway::bind();
    $this->organization = Organization::factory()->create(['personal' => false]);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->sync = resolve(StripeSeatSync::class);
});

function subscribed(Organization $organization, ?int $quantity, string $state = 'active'): void
{
    $factory = Subscription::factory()->withPrice('price_pro_m');
    $factory = $state === 'canceled' ? $factory->canceled() : $factory;
    $factory->create(['organization_id' => $organization->id, 'quantity' => $quantity]);
}

it('binds the Stripe sync only while billing is enabled', function (): void {
    expect(resolve(SeatSync::class))->toBeInstanceOf(StripeSeatSync::class);

    config(['billing.enabled' => false]);

    expect(resolve(SeatSync::class))->toBeInstanceOf(NullSeatSync::class);
});

it('does nothing without a live subscription', function (): void {
    $this->sync->sync($this->organization);
    subscribed($this->organization, 5, 'canceled');
    $this->sync->sync($this->organization);

    expect($this->gateway->calls)->toBe([]);
});

it('sends the active member count when it differs', function (): void {
    subscribed($this->organization, 1);
    User::factory()->count(2)->forOrganization($this->organization, 'Member')->create();

    $this->sync->sync($this->organization);

    expect($this->gateway->calls)->toBe([['updateQuantity', $this->organization->id, 3]]);
});

it('sends nothing when the quantity already matches', function (): void {
    subscribed($this->organization, 1);

    $this->sync->sync($this->organization);

    expect($this->gateway->calls)->toBe([]);
});

it('does not bill suspended, inactive or deleted members', function (): void {
    subscribed($this->organization, 4);
    User::factory()->count(3)->forOrganization($this->organization, 'Member')->create();
    $members = $this->organization->memberships()->where('user_id', '!=', $this->owner->id)->get();
    $members[0]->forceFill(['status' => MembershipStatus::Suspended])->save();
    $members[1]->user->forceFill(['is_active' => false])->save();
    $members[2]->user->delete();

    $this->sync->sync($this->organization);

    expect($this->gateway->calls)->toBe([['updateQuantity', $this->organization->id, 1]]);
});

it('never sends less than the configured minimum', function (): void {
    config(['billing.seat_sync_minimum' => 2]);
    subscribed($this->organization, 5);

    $this->sync->sync($this->organization);

    expect($this->gateway->calls)->toBe([['updateQuantity', $this->organization->id, 2]]);
});

it('reads the quantity of a multi-price subscription from its plan item', function (): void {
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => null]);
    $subscription = Subscription::factory()->create(['organization_id' => $this->organization->id, 'stripe_price' => null, 'quantity' => null]);
    SubscriptionItem::factory()->create(['subscription_id' => $subscription->id, 'stripe_price' => 'price_pro_m', 'quantity' => 1]);

    $this->sync->sync($this->organization);

    expect($this->gateway->calls)->toBe([]);

    User::factory()->count(2)->forOrganization($this->organization, 'Member')->create();
    $this->sync->sync($this->organization);

    expect($this->gateway->calls)->toBe([['updateQuantity', $this->organization->id, 3]]);
});
