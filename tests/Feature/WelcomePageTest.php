<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;

it('Welcome lists the feature groups in FEATURES.md order', function (): void {
    preg_match_all('/^## (.+)$/m', (string) file_get_contents(base_path('FEATURES.md')), $headings);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('welcome')
            ->where('featureGroups', fn ($groups): bool => collect($groups)->pluck('title')->all() === $headings[1]
                && collect($groups)->flatMap(fn ($group) => collect($group['items'])->pluck('slug'))->sort()->values()->all() === collect(expectedFeatureSlugs())->sort()->values()->all())
            ->has('docSections', 6)
            ->where('docSections.0.pages', fn ($pages): bool => count($pages) <= 4)
            ->where('canRegister', true));
});

it('Welcome ships the Dutch hero and the public pages answer in Dutch', function (): void {
    $this->withSession(['locale' => 'nl'])->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('translations', fn ($strings): bool => $strings['site.hero_title'] === 'Start je SaaS met het zware werk al gedaan.'
                && $strings['site.welcome_title'] === 'Laravel-starterkit'));

    $this->withSession(['locale' => 'nl'])->get(route('features.index'))->assertOk();
    $this->withSession(['locale' => 'nl'])->get(route('docs.index'))->assertOk();
});
