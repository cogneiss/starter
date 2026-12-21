<?php

declare(strict_types=1);

use App\Billing\CurrentPlan;
use App\Enums\KnownFeatures;
use App\Models\FeatureOverride;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Pennant\Feature;

beforeEach(function (): void {
    config()->set('billing.enabled', true);
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);

    $this->organization = Organization::factory()->create(['personal' => false]);
});

function subscribeToPrice(Organization $organization, string $price, string $state = 'active'): void
{
    $factory = Subscription::factory()->withPrice($price);
    $factory = match ($state) {
        'canceled' => $factory->canceled(),
        'past_due' => $factory->pastDue(),
        default => $factory,
    };

    $factory->create(['organization_id' => $organization->id]);
}

it('puts an organization with no subscription on the default plan', function (): void {
    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free')
        ->and(KnownFeatures::AiAssistEnabled->enabledFor($this->organization))->toBeFalse()
        ->and(Feature::for($this->organization)->value(KnownFeatures::API_RATE_TIER))->toBe('standard');
});

it('maps a live subscription price to its plan', function (): void {
    subscribeToPrice($this->organization, 'price_pro_y');

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('pro')
        ->and(KnownFeatures::AiAssistEnabled->enabledFor($this->organization))->toBeTrue()
        ->and(KnownFeatures::SocialLoginEnabled->enabledFor($this->organization))->toBeFalse()
        ->and(Feature::for($this->organization)->value(KnownFeatures::API_RATE_TIER))->toBe('pro');
});

it('keeps a past due subscription on its plan', function (): void {
    subscribeToPrice($this->organization, 'price_pro_m', 'past_due');

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('pro');
});

it('drops an ended subscription back to the default plan', function (): void {
    subscribeToPrice($this->organization, 'price_pro_m', 'canceled');

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free');
});

it('falls back to the default plan and warns for an unknown price', function (): void {
    Log::spy();
    subscribeToPrice($this->organization, 'price_unknown');

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free');

    Log::shouldHaveReceived('warning')->once()->with('Subscription price maps to no plan', ['price' => 'price_unknown']);
});

it('falls back to the default plan when the subscription has no price', function (): void {
    Subscription::factory()->create(['organization_id' => $this->organization->id]);

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free');
});

it('lets a live override beat the plan', function (): void {
    subscribeToPrice($this->organization, 'price_pro_m');
    FeatureOverride::factory()->create([
        'organization_id' => $this->organization->id,
        'feature' => KnownFeatures::AiAssistEnabled->value,
        'value' => false,
    ]);

    expect(KnownFeatures::AiAssistEnabled->enabledFor($this->organization))->toBeFalse();
});

it('lets an explicit plan value beat the config default', function (): void {
    config()->set('features.defaults.social-login-enabled', true);
    config()->set('billing.plans.pro.features', ['social-login-enabled' => false]);
    subscribeToPrice($this->organization, 'price_pro_m');

    expect(KnownFeatures::SocialLoginEnabled->enabledFor($this->organization))->toBeFalse();
});

it('caches the plan for sixty seconds under the organization key', function (): void {
    subscribeToPrice($this->organization, 'price_pro_m');
    resolve(CurrentPlan::class)->for($this->organization);

    expect(Cache::get($this->organization->cacheKey('plan')))->toBe('pro');

    Subscription::withoutOrganizationScope()->delete();

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('pro');

    Cache::forget($this->organization->cacheKey('plan'));

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free');
});

it('exempts personal organizations from plans', function (): void {
    $personal = Organization::factory()->create(['personal' => true]);
    subscribeToPrice($personal, 'price_pro_m');

    expect(resolve(CurrentPlan::class)->for($personal)->key)->toBe('free');

    config()->set('billing.exempt_personal', false);

    expect(resolve(CurrentPlan::class)->for($personal)->key)->toBe('pro');
});

it('ignores subscriptions while billing is disabled', function (): void {
    config()->set('billing.enabled', false);
    subscribeToPrice($this->organization, 'price_pro_m');

    expect(resolve(CurrentPlan::class)->for($this->organization)->key)->toBe('free')
        ->and(Feature::for($this->organization)->value(KnownFeatures::API_RATE_TIER))->toBe('standard');
});

it('uses the default plan with no organization', function (): void {
    expect(resolve(CurrentPlan::class)->for(null)->key)->toBe('free')
        ->and(KnownFeatures::rateTierFor(null))->toBe('standard');
});
