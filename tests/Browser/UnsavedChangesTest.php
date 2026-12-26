<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * A half-filled form asks before an in-app link throws it away.
 *
 * The role create page stands in for every guarded form: a clean form never
 * asks, a dirty one asks once per link, and saving is not leaving.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create();

    $this->actingAs(User::factory()->forOrganization($this->organization)->create());
});

it('navigates without a question while the form is clean', function (): void {
    visit('/settings/roles/create')
        ->wait(1)
        ->click('[data-test="cancel-role-link"]')
        ->assertPathIs('/settings/roles')
        ->assertMissing('[data-test="confirm-dialog"]');
});

it('asks on a dirty form, stays on keep editing and leaves on leave page', function (): void {
    $page = visit('/settings/roles/create')
        ->wait(1)
        ->fill('name', 'Auditor')
        ->click('[data-test="cancel-role-link"]')
        ->assertPresent('[data-test="confirm-dialog"]')
        ->assertNoAccessibilityIssues(level: 3);

    $page->click('[data-test="confirm-cancel"]')
        ->assertMissing('[data-test="confirm-dialog"]')
        ->assertPathIs('/settings/roles/create')
        ->assertValue('name', 'Auditor');

    $page->click('[data-test="cancel-role-link"]')
        ->assertPresent('[data-test="confirm-dialog"]')
        ->click('[data-test="confirm-proceed"]')
        ->assertPathIs('/settings/roles')
        ->assertNoConsoleLogs();
});

it('does not ask when the form is saved', function (): void {
    visit('/settings/roles/create')
        ->wait(1)
        ->fill('name', 'Auditor')
        ->click('[data-test="save-role-button"]')
        ->assertPathIs('/settings/roles')
        ->assertMissing('[data-test="confirm-dialog"]');

    expect(Role::query()->where('name', 'Auditor')->exists())->toBeTrue();
});
