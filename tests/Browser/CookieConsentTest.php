<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;

/**
 * The banner is a plain region, so it must load under the enforcing policy
 * without a console line, and a choice must survive a reload.
 */
beforeEach(function (): void {
    $this->actingAs(User::factory()->forOrganization(Organization::factory()->create())->create());

    config()->set('services.posthog.key', 'phc_test');
});

it('shows the banner on the public, auth and app pages without a csp violation', function (string $path): void {
    visit($path)->wait(1)
        ->assertPresent('[data-test="cookie-consent"]')
        ->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors();
})->with(['/', '/login', '/dashboard']);

it('gives accept and decline the same look', function (): void {
    visit('/')->wait(1)
        ->assertScript("document.querySelector('[data-test=cookie-accept]').className === document.querySelector('[data-test=cookie-decline]').className", true);
});

it('hides the banner after declining and keeps it hidden after a reload', function (): void {
    $page = visit('/')->wait(1)
        ->click('[data-test="cookie-decline"]')
        ->wait(1)
        ->assertMissing('[data-test="cookie-consent"]');

    $page->navigate('/')->wait(1)
        ->assertMissing('[data-test="cookie-consent"]')
        ->assertNoConsoleLogs();
});

it('brings the banner back from the footer link', function (): void {
    visit('/')->wait(1)
        ->click('[data-test="cookie-decline"]')
        ->wait(1)
        ->click('[data-test="cookie-settings"]')
        ->wait(1)
        ->assertPresent('[data-test="cookie-consent"]')
        ->assertNoConsoleLogs();
});

it('shows no banner without a key', function (): void {
    config()->set('services.posthog.key');

    visit('/')->wait(1)
        ->assertMissing('[data-test="cookie-consent"]')
        ->assertNoConsoleLogs();
});
