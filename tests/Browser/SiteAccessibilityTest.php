<?php

declare(strict_types=1);

it('Marketing and docs pages are accessible and show the nav', function (string $url, string $title): void {
    visit($url)
        ->wait(1)
        ->assertNoAccessibilityIssues(level: 3)
        ->assertNoJavaScriptErrors()
        ->assertTitle($title)
        ->assertSee('Features')
        ->assertSee('Docs')
        ->assertSee('Blog')
        ->assertSee('Changelog')
        ->assertSee('GitHub')
        ->assertSee('Log in');
})->with([
    'home' => ['/', 'Laravel starter kit - Laravel'],
    'features index' => ['/features', 'Features - Laravel'],
    'feature page' => ['/features/authentication', 'Authentication - Laravel'],
    'docs index' => ['/docs', 'Docs - Laravel'],
    'docs page' => ['/docs/getting-started/setup', 'Setup - Laravel'],
]);

it('Marks the current docs page in the sidebar', function (): void {
    visit('/docs/getting-started/setup')
        ->wait(1)
        ->assertPresent('nav a[aria-current="page"][href$="/docs/getting-started/setup"]');
});
