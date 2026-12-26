<?php

declare(strict_types=1);

/**
 * One component that throws while rendering must not blank what is around it.
 *
 * The gallery's crash section throws on purpose. React logs a caught error by
 * design, so this file does not assert an empty console.
 */
it('shows a panel in place of the section that crashed and keeps the rest', function (): void {
    $page = visit('/_value-gallery');

    $page->click('[data-test="crash"]')
        ->assertPresent('[data-test="error-panel"][role="alert"]')
        ->assertSeeIn('[data-test="error-panel"]', 'This part of the page stopped working')
        ->assertDontSeeIn('[data-test="error-panel"]', 'Gallery crash')
        ->assertPresent('[data-test="with-value"]')
        ->assertSeeIn('[data-test="with-value"]', '$1,234.50');
});

it('brings the section back when the person tries again', function (): void {
    $page = visit('/_value-gallery');

    $page->click('[data-test="crash"]')
        ->assertPresent('[data-test="error-panel"]')
        ->click('Try again')
        ->assertMissing('[data-test="error-panel"]')
        ->assertPresent('[data-test="crash"]');
});

it('passes an accessibility audit on the panel', function (): void {
    $page = visit('/_value-gallery')
        ->click('[data-test="crash"]')
        ->assertPresent('[data-test="error-panel"]');

    // The rest of the gallery is a specimen sheet with no landmarks, so the audit
    // is scoped to the panel under test rather than the whole document.
    $page->script((string) file_get_contents(base_path('vendor/pestphp/pest-plugin-browser/resources/js/axe.min.js')));

    $violations = $page->script('async () => (await window.axe.run(\'[data-test="error-panel"]\')).violations.map((violation) => violation.id)');

    expect($violations)->toBe([]);
});
