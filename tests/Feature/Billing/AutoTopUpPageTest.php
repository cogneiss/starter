<?php

declare(strict_types=1);

use App\Enums\AiAutoTopUpStop;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use App\Models\Organization;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'billing.auto_top_up.enabled' => true,
        'billing.credit_packs.small.stripe_price' => 'price_pack_s',
        'billing.credit_packs.large.stripe_price' => null,
    ]);

    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_page']);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

it('has no auto top-up prop while the platform switch is off or no pack is for sale', function (string $off): void {
    match ($off) {
        'switch' => config(['billing.auto_top_up.enabled' => false]),
        default => config(['billing.credit_packs.small.stripe_price' => null]),
    };

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('autoTopUp', null));
})->with(['switch', 'no priced pack']);

it('offers the defaults when nothing is saved', function (): void {
    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('autoTopUp.enabled', false)
            ->where('autoTopUp.pack', 'small')
            ->where('autoTopUp.thresholdMicros', 5_000_000)
            ->where('autoTopUp.monthlyLimit', 3)
            ->where('autoTopUp.usedThisMonth', 0)
            ->where('autoTopUp.stoppedReason', null)
            ->where('autoTopUp.thresholds', [5_000_000, 10_000_000, 25_000_000, 50_000_000])
            ->where('autoTopUp.maxPerMonth', 10));
});

it('shows the saved values and counts this month and this organization only', function (): void {
    AiAutoTopUpSetting::factory()->create([
        'organization_id' => $this->organization->id,
        'enabled' => true,
        'threshold_micros' => 25_000_000,
        'monthly_limit' => 5,
    ]);
    AiAutoTopUp::factory()->count(2)->create(['organization_id' => $this->organization->id]);
    AiAutoTopUp::factory()->create(['organization_id' => $this->organization->id, 'created_at' => now()->utc()->startOfMonth()->subDay()]);
    AiAutoTopUp::factory()->create();

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('autoTopUp.enabled', true)
            ->where('autoTopUp.thresholdMicros', 25_000_000)
            ->where('autoTopUp.monthlyLimit', 5)
            ->where('autoTopUp.usedThisMonth', 2)
            ->where('autoTopUp.stoppedReason', null));
});

it('reports why it stopped only while it is off', function (): void {
    $setting = AiAutoTopUpSetting::factory()->create([
        'organization_id' => $this->organization->id,
        'enabled' => false,
        'disabled_reason' => AiAutoTopUpStop::CardMissing,
    ]);

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('autoTopUp.stoppedReason', 'card_missing'));

    $setting->forceFill(['enabled' => true])->save();

    $this->actingAs($this->owner)
        ->get(route('organization-billing.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('autoTopUp.stoppedReason', null));
});

it('has copy for every stop reason in both languages', function (AiAutoTopUpStop $reason): void {
    foreach (['en', 'nl'] as $locale) {
        $key = "ui.billing.credits.auto.stopped.{$reason->value}";

        expect(trans($key, [], $locale))->not->toBe($key);
    }
})->with(AiAutoTopUpStop::cases());

it('says it saved the choice', function (): void {
    $this->actingAs($this->owner)
        ->put(route('organization-billing.auto-top-up'), ['enabled' => false])
        ->assertRedirect(route('organization-billing.show'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('ui.billing.credits.auto.saved')]);
});
