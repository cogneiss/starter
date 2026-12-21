<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Schema;

it('keys the billable organization by organization_id for Cashier', function (): void {
    expect(new Organization()->getForeignKey())->toBe('organization_id');
});

it('adds the Cashier customer columns to organizations', function (): void {
    expect(Schema::hasColumns('organizations', ['stripe_id', 'pm_type', 'pm_last_four', 'trial_ends_at']))->toBeTrue();
});

it('scopes subscriptions to the bound organization and reaches items through them', function (): void {
    $mine = Organization::factory()->create();
    $other = Organization::factory()->create();

    $subscription = Subscription::factory()->for($mine)->create();
    $item = SubscriptionItem::factory()->for($subscription, 'subscription')->create();
    Subscription::factory()->for($other)->create();

    resolve(OrganizationContext::class)->set($mine);

    expect(Subscription::query()->pluck('id')->all())->toBe([$subscription->id])
        ->and($subscription->organization->is($mine))->toBeTrue()
        ->and($subscription->items->pluck('id')->all())->toBe([$item->id])
        ->and(SubscriptionItem::factory()->make()->subscription_id)->not->toBeNull();
});

it('removes subscriptions, items and media when the organization is deleted for good', function (): void {
    $organization = Organization::factory()->create();
    $subscription = Subscription::factory()->for($organization)->create();
    $item = SubscriptionItem::factory()->for($subscription, 'subscription')->create();
    $media = OrganizationContext::run($organization, fn (): Media => Media::factory()->create(['organization_id' => $organization->id]));

    $organization->forceDelete();

    expect(Subscription::withoutOrganizationScope()->whereKey($subscription->id)->exists())->toBeFalse()
        ->and(SubscriptionItem::query()->whereKey($item->id)->exists())->toBeFalse()
        ->and(Media::withoutOrganizationScope()->whereKey($media->id)->exists())->toBeFalse();
});

it('round-trips media attached to a model with a UUID key', function (): void {
    $organization = Organization::factory()->create();
    resolve(OrganizationContext::class)->set($organization);

    $media = Media::factory()->create([
        'organization_id' => $organization->id,
        'model_type' => $organization->getMorphClass(),
        'model_id' => $organization->id,
    ]);

    $found = Media::query()->findOrFail($media->id);

    expect($found->model_id)->toBe($organization->id)
        ->and($found->model)->toBeInstanceOf(Organization::class)
        ->and($found->model->is($organization))->toBeTrue();
});

it('hides another organizations media', function (): void {
    $mine = Organization::factory()->create();
    $other = Organization::factory()->create();
    OrganizationContext::run($other, fn (): Media => Media::factory()->create(['organization_id' => $other->id]));

    resolve(OrganizationContext::class)->set($mine);

    expect(Media::query()->count())->toBe(0);
});

it('uses the application media model', function (): void {
    expect(config('media-library.media_model'))->toBe(Media::class);
});
