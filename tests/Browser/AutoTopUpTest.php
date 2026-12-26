<?php

declare(strict_types=1);

use App\Models\AiAutoTopUpSetting;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'billing.auto_top_up.enabled' => true,
        'billing.credit_packs.small.stripe_price' => 'price_pack_s',
    ]);

    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_browser']);
    Subscription::factory()->for($this->organization)->create();

    $this->actingAs(User::factory()->forOrganization($this->organization)->create());
});

function autoTopUpSetting(Organization $organization): ?AiAutoTopUpSetting
{
    return AiAutoTopUpSetting::withoutOrganizationScope()->where('organization_id', $organization->id)->first();
}

it('turns automatic top-up on with consent and keeps it on after a reload', function (): void {
    $page = visit('/settings/billing')->wait(1);

    $page->click('[data-test="auto-top-up-enabled"]')
        ->click('[data-test="auto-top-up-consent"]')
        ->click('[data-test="auto-top-up-save"]')
        ->wait(2)
        ->assertNoConsoleLogs();

    expect(autoTopUpSetting($this->organization)->enabled)->toBeTrue();

    $reloaded = visit('/settings/billing')->wait(1);

    expect($reloaded->script("document.querySelector('[data-test=\"auto-top-up-enabled\"]').getAttribute('aria-checked')"))->toBe('true');

    $reloaded->assertNoConsoleLogs();
});

it('refuses to turn it on without consent', function (): void {
    visit('/settings/billing')
        ->wait(1)
        ->click('[data-test="auto-top-up-enabled"]')
        ->click('[data-test="auto-top-up-save"]')
        ->wait(2)
        ->assertSee('consent')
        ->assertNoConsoleLogs();

    expect(autoTopUpSetting($this->organization))->toBeNull();
});
