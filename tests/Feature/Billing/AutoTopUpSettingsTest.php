<?php

declare(strict_types=1);

use App\Enums\AiAutoTopUpStop;
use App\Models\Activity;
use App\Models\AiAutoTopUpSetting;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'billing.auto_top_up.enabled' => true,
        'billing.credit_packs.small.stripe_price' => 'price_pack_s',
        'billing.credit_packs.large.stripe_price' => null,
    ]);

    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_topup']);
    Subscription::factory()->for($this->organization)->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function topUpBody(array $overrides = []): array
{
    return array_replace([
        'enabled' => true,
        'pack' => 'small',
        'threshold_micros' => 10_000_000,
        'monthly_limit' => 4,
        'consent' => true,
    ], $overrides);
}

function settingsFor(Organization $organization): ?AiAutoTopUpSetting
{
    return AiAutoTopUpSetting::withoutOrganizationScope()->where('organization_id', $organization->id)->first();
}

it('stores the choice with consent and one audit entry when an owner turns it on', function (): void {
    $this->actingAs($this->owner)
        ->put(route('organization-billing.auto-top-up'), topUpBody())
        ->assertRedirect(route('organization-billing.show'));

    $setting = settingsFor($this->organization);
    $entry = Activity::withoutOrganizationScope()
        ->where('organization_id', $this->organization->id)
        ->where('event', 'billing_auto_top_up_updated')
        ->sole();

    expect($setting->enabled)->toBeTrue()
        ->and($setting->pack)->toBe('small')
        ->and($setting->threshold_micros)->toBe(10_000_000)
        ->and($setting->monthly_limit)->toBe(4)
        ->and($setting->consented_by_id)->toBe($this->owner->id)
        ->and($setting->consented_at)->not->toBeNull()
        ->and($setting->terms_version)->toBe('2026-12')
        ->and($setting->disabled_reason)->toBeNull()
        ->and($entry->causer_id)->toBe($this->owner->id)
        ->and($entry->properties['before']['enabled'])->toBeFalse()
        ->and($entry->properties['after'])->toBe([
            'enabled' => true,
            'pack' => 'small',
            'threshold_micros' => 10_000_000,
            'monthly_limit' => 4,
            'terms_version' => '2026-12',
        ]);
});

it('keeps the consent and the values when it is turned off, and a second save leaves one row', function (): void {
    $this->actingAs($this->owner)->put(route('organization-billing.auto-top-up'), topUpBody())->assertRedirect();
    $this->actingAs($this->owner)->put(route('organization-billing.auto-top-up'), ['enabled' => false])->assertRedirect();

    $setting = settingsFor($this->organization);

    expect(AiAutoTopUpSetting::withoutOrganizationScope()->where('organization_id', $this->organization->id)->count())->toBe(1)
        ->and($setting->enabled)->toBeFalse()
        ->and($setting->pack)->toBe('small')
        ->and($setting->monthly_limit)->toBe(4)
        ->and($setting->consented_by_id)->toBe($this->owner->id)
        ->and($setting->terms_version)->toBe('2026-12')
        ->and($setting->disabled_reason)->toBeNull();
});

it('stores a switched-off row when nothing was ever chosen', function (): void {
    $this->actingAs($this->owner)->put(route('organization-billing.auto-top-up'), ['enabled' => false])->assertRedirect();

    expect(settingsFor($this->organization)->enabled)->toBeFalse();
});

it('clears an earlier stop reason when a person turns it on again', function (): void {
    AiAutoTopUpSetting::factory()->create([
        'organization_id' => $this->organization->id,
        'disabled_reason' => AiAutoTopUpStop::PaymentRefused,
    ]);

    $this->actingAs($this->owner)->put(route('organization-billing.auto-top-up'), topUpBody())->assertRedirect();

    expect(settingsFor($this->organization)->disabled_reason)->toBeNull();
});

it('refuses a body that is not valid and stores nothing', function (array $overrides, string $field): void {
    $this->actingAs($this->owner)
        ->put(route('organization-billing.auto-top-up'), topUpBody($overrides))
        ->assertSessionHasErrors($field);

    expect(settingsFor($this->organization))->toBeNull();
})->with([
    'no consent' => [['consent' => false], 'consent'],
    'unknown pack' => [['pack' => 'huge'], 'pack'],
    'unpriced pack' => [['pack' => 'large'], 'pack'],
    'threshold outside the presets' => [['threshold_micros' => 7_000_000], 'threshold_micros'],
    'threshold above the pack credit' => [['threshold_micros' => 25_000_000], 'threshold_micros'],
    'threshold above the pack credit, as the form posts it' => [['enabled' => '1', 'threshold_micros' => '25000000', 'monthly_limit' => '3', 'consent' => '1'], 'threshold_micros'],
    'limit of zero' => [['monthly_limit' => 0], 'monthly_limit'],
    'limit above the maximum' => [['monthly_limit' => 11], 'monthly_limit'],
]);

it('refuses to turn on without a Stripe customer', function (): void {
    $this->organization->forceFill(['stripe_id' => null])->save();

    $this->actingAs($this->owner)
        ->put(route('organization-billing.auto-top-up'), topUpBody())
        ->assertSessionHasErrors(['enabled' => __('ui.billing.no_customer')]);

    expect(settingsFor($this->organization))->toBeNull();
});

it('refuses to turn on without an active subscription, and still turns off', function (?string $status): void {
    Subscription::withoutOrganizationScope()->delete();

    if ($status !== null) {
        Subscription::factory()->for($this->organization)->create(['stripe_status' => $status]);
    }

    $this->actingAs($this->owner)
        ->putJson(route('organization-billing.auto-top-up'), topUpBody())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['enabled' => __('ui.billing.credits.auto.subscription_required')]);

    expect(settingsFor($this->organization))->toBeNull();

    $this->actingAs($this->owner)->put(route('organization-billing.auto-top-up'), ['enabled' => false])->assertRedirect();
})->with([null, 'trialing', 'past_due', 'canceled']);

it('is a 404 while the platform switch is off', function (): void {
    config(['billing.auto_top_up.enabled' => false]);

    $this->actingAs($this->owner)->put(route('organization-billing.auto-top-up'), topUpBody())->assertNotFound();

    expect(settingsFor($this->organization))->toBeNull();
});

it('is a 404 while billing is off', function (): void {
    config(['billing.enabled' => false]);

    $this->actingAs($this->owner)->put(route('organization-billing.auto-top-up'), topUpBody())->assertNotFound();
});

it('is a 403 for a member who cannot manage billing, as on the credit pack route', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->put(route('organization-billing.auto-top-up'), topUpBody())->assertForbidden();

    expect(settingsFor($this->organization))->toBeNull();
});

it('neither reads nor changes the setting of another organization', function (): void {
    $other = Organization::factory()->create(['personal' => false]);
    $foreign = AiAutoTopUpSetting::factory()->create(['organization_id' => $other->id, 'pack' => 'large', 'monthly_limit' => 9]);

    $this->actingAs($this->owner)->put(route('organization-billing.auto-top-up'), topUpBody())->assertRedirect();

    expect($foreign->fresh()->pack)->toBe('large')
        ->and($foreign->fresh()->monthly_limit)->toBe(9)
        ->and(settingsFor($this->organization)->pack)->toBe('small');
});
