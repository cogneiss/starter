<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;

/**
 * A saved colour has to reach the screen, not just the database: the palette
 * sits in the document head, so it only changes through a full page load.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create();

    $this->actingAs(User::factory()->forOrganization($this->organization)->create());
});

it('repaints the interface after a brand colour is saved', function (): void {
    $page = visit('/settings/organization')->wait(1);

    $before = $page->script("getComputedStyle(document.documentElement).getPropertyValue('--primary').trim()");

    $page->fill('[data-test="brand_primary_color-hex"]', '#7C3AED')
        ->click('[data-test="update-organization-button"]')
        ->wait(2)
        ->assertSee('Organization updated.')
        ->assertNoConsoleLogs();

    $after = $page->script("getComputedStyle(document.documentElement).getPropertyValue('--primary').trim()");

    expect($after)->not->toBe($before)
        ->and($this->organization->refresh()->brand_primary_color)->toBe('#7C3AED');
});

it('clears a saved colour with the default button', function (): void {
    $this->organization->update(['brand_primary_color' => '#7C3AED']);

    visit('/settings/organization')
        ->wait(1)
        ->click('[data-test="brand_primary_color-reset"]')
        ->click('[data-test="update-organization-button"]')
        ->wait(2)
        ->assertNoConsoleLogs();

    expect($this->organization->refresh()->brand_primary_color)->toBeNull();
});

it('stays accessible with a pale yellow brand in light and dark', function (): void {
    $this->organization->update([
        'brand_primary_color' => '#FFF59D',
        'brand_accent_color' => '#FFF59D',
    ]);

    visit('/settings/organization')->wait(1)->assertNoAccessibilityIssues(level: 3)->assertNoConsoleLogs();

    visit('/settings/organization')->inDarkMode()->wait(1)->assertNoAccessibilityIssues(level: 3)->assertNoConsoleLogs();
});
