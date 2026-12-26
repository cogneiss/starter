<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;

/**
 * The banner is a plain region, so it must load under the enforcing policy
 * without a console line, and a choice must survive a reload. Nobody is signed
 * in unless a case says so: /login is a guest page and would redirect away.
 */
beforeEach(function (): void {
    config()->set('services.posthog.key', 'phc_test');
});

it('shows the banner on the public pages without a csp violation', function (string $path): void {
    visit($path)->wait(1)
        ->assertPathIs($path)
        ->assertPresent('[data-test="cookie-consent"]')
        ->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors();
})->with(['/', '/login']);

it('shows the banner in the app shell without a csp violation', function (): void {
    config()->set('services.posthog.key');
    $user = User::factory()->forOrganization(Organization::factory()->create())->create();
    $this->actingAs($user);
    config()->set('services.posthog.key', 'phc_test');

    visit('/dashboard')->wait(1)
        ->assertPathIs('/dashboard')
        ->assertPresent('[data-test="cookie-consent"]')
        ->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors();
});

it('links the terms and the privacy notice in the footer', function (): void {
    visit('/')->wait(1)
        ->assertPresent('footer a[href$="/legal/terms"]')
        ->assertPresent('footer a[href$="/legal/privacy"]');
});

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

it('moves focus to the banner when it is reopened and back when it closes', function (): void {
    visit('/')->wait(1)
        ->click('[data-test="cookie-decline"]')
        ->wait(1)
        ->click('[data-test="cookie-settings"]')
        ->wait(1)
        ->assertScript("document.activeElement === document.querySelector('[data-test=cookie-consent]')", true)
        ->click('[data-test="cookie-accept"]')
        ->wait(1)
        ->assertScript("document.activeElement === document.querySelector('[data-test=cookie-settings]')", true);
});

it('shows no banner without a key', function (): void {
    config()->set('services.posthog.key');

    visit('/')->wait(1)
        ->assertMissing('[data-test="cookie-consent"]')
        ->assertNoConsoleLogs();
});
