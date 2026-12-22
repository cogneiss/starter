<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;

it('renders the api docs under the enforced policy', function (): void {
    $organization = Organization::factory()->create();

    $this->actingAs(User::factory()->forOrganization($organization)->create());

    $page = visit('/docs/api')->wait(3);

    // The browser writes CSP and integrity failures to the console itself,
    // which the plugin's console.log capture never sees. Chromium keeps the
    // violation reports, so read them back from there.
    $violations = $page->script(<<<'JS'
        () => new Promise((resolve) => {
            const found = [];
            new ReportingObserver(
                (reports) => reports.forEach((report) => found.push(`${report.body.effectiveDirective} ${report.body.blockedURL} ${report.body.sample ?? ''}`)),
                { types: ['csp-violation'], buffered: true },
            ).observe();
            setTimeout(() => resolve(found), 500);
        })
        JS);

    // A failed integrity check leaves the script unrun and the sheet unset.
    $loaded = $page->script(<<<'JS'
        () => ({
            script: customElements.get('elements-api') !== undefined,
            stylesheet: document.querySelector('link[href*="unpkg.com"]').sheet !== null,
        })
        JS);

    expect($violations)->toBe([])
        ->and($loaded)->toBe(['script' => true, 'stylesheet' => true]);

    $page->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors()
        ->assertSee('/organizations');
});

it('try it values are not persisted', function (): void {
    $organization = Organization::factory()->create();

    $this->actingAs(User::factory()->forOrganization($organization)->create());

    $page = visit('/docs/api')->wait(3);

    $stored = $page->script(<<<'JS'
        () => {
            localStorage.setItem('TryIt_securitySchemeValues', 'x');

            return localStorage.getItem('TryIt_securitySchemeValues');
        }
        JS);

    expect($stored)->toBeNull();

    $page->assertSee('/organizations');
});
