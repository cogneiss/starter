<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

it('Docs serves every wiki page and SETUP.md without a database query', function (): void {
    $pages = expectedDocPages();

    expect($pages)->toHaveCount(106);

    DB::enableQueryLog();

    foreach ($pages as $page) {
        $this->get('/docs/'.$page)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->component('docs/show'));
    }

    expect(DB::getQueryLog())->toBeEmpty();
});

it('Docs index groups the pages by section in order', function (): void {
    $this->get(route('docs.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('docs/index')
            ->where('sections.0.section', 'getting-started')
            ->where('sections.0.label', 'Getting started')
            ->where('sections.0.pages.0.title', 'Setup')
            ->where('sections.1.section', 'features'));
});

it('Docs page carries its title, source link and sidebar', function (): void {
    $this->get(route('docs.show', ['section' => 'getting-started', 'page' => 'setup']))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('page.title', 'Setup')
            ->where('page.sourceUrl', config('site.repository_url').'/blob/main/SETUP.md')
            ->has('sections', 6));
});

it('Docs translates the setup title', function (): void {
    $this->withSession(['locale' => 'nl'])->get('/docs/getting-started/setup')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('page.title', 'Installatie'));
});

it('Docs answers 404 for pages that are not served', function (string $path): void {
    $this->get($path)->assertNotFound();
})->with([
    '/docs/domains/auth-drivers',
    '/docs/_meta/lint',
    '/docs/getting-started/nope',
    '/docs/nope/setup',
    '/docs/features/pages.md',
    '/docs/..%2F..%2F.env/x',
    '/docs/%2e%2e/%2e%2e',
]);
