<?php

declare(strict_types=1);

use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\User;

/**
 * The calendar replaces the native date inputs so a date looks and behaves the
 * same in every browser. The typed inputs stay inside it: range mode always
 * starts with a start date, so they are the only way to say "until X".
 */
function memberList(): User
{
    $organization = Organization::factory()->create();

    $owner = User::factory()->forOrganization($organization)->create(['name' => 'Aaron Owner']);

    test()->actingAs($owner);

    return $owner;
}

it('filters a list by an end date alone and clears it again', function (): void {
    memberList();

    $page = visit('/settings/members')->wait(1);

    $page->click('[data-test="filter-joined-trigger"]')
        ->fill('[data-test="filter-joined-to"]', '2099-01-31')
        ->waitForText('Aaron Owner')
        ->assertScript("window.location.search.includes('f%5Bjoined%5D%5Bto%5D=2099-01-31')")
        ->assertScript("!window.location.search.includes('f%5Bjoined%5D%5Bfrom%5D')")
        ->assertNoAccessibilityIssues(level: 3)
        ->click('[data-test="filter-joined-clear"]')
        ->assertQueryStringMissing('f')
        ->assertNoConsoleLogs();
});

it('sets an open-ended range from a preset', function (): void {
    memberList();

    $page = visit('/settings/members')->wait(1);

    $page->click('[data-test="filter-joined-trigger"]')
        ->click('[data-test="filter-joined-preset-last_7"]')
        ->assertScript("window.location.search.includes('f%5Bjoined%5D%5Bfrom%5D=')")
        ->assertScript("!window.location.search.includes('f%5Bjoined%5D%5Bto%5D=')")
        ->assertNoConsoleLogs();
});

it('submits a chosen expiry day and disables days before the minimum', function (): void {
    $owner = memberList();

    $page = visit('/settings/api-tokens')->wait(1);

    $page->fill('#name', 'Calendar token')
        ->click('label[for="ability-read:users"]')
        ->click('[data-test="expires_at-trigger"]')
        ->assertScript('document.querySelector("[role=dialog] button[data-day][disabled], [data-slot=popover-content] button[data-day][disabled]") !== null')
        ->assertNoAccessibilityIssues(level: 3)
        ->script('Array.from(document.querySelectorAll("[data-slot=popover-content] td:not([data-disabled=true]):not([data-outside=true]) button")).pop().click()');

    $page->click('[data-test="create-token-button"]')->wait(1)
        ->assertPresent('[data-test="plain-text-token"]')
        ->assertNoConsoleLogs();

    expect(ApiToken::withoutOrganizationScope()->where('created_by', $owner->id)->sole()->expires_at)->not->toBeNull();
});
