<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;

it('saves a spaced phone number and shows it back as a link', function (): void {
    $this->actingAs(User::factory()->forOrganization(Organization::factory()->create())->create());

    $page = visit('/settings/profile')->wait(1);

    $page->fill('[data-test="phone-input"]', '+31 6 1234 5678')
        ->click('Save')
        ->wait(2)
        ->assertPresent('[data-test="phone-value"][href="tel:+31612345678"]')
        ->assertNoAccessibilityIssues()
        ->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors();
});
