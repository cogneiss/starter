<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * Named features per section slug, read from FEATURES.md without the loader.
 *
 * @return array<string, list<string>>
 */
function expectedNamedFeatures(): array
{
    $named = [];
    $slug = null;
    $group = '';
    $fenced = false;
    $previous = '';

    foreach (file(base_path('FEATURES.md'), FILE_IGNORE_NEW_LINES) as $line) {
        $fenced = preg_match('/^\s*(```|~~~)/', $line) === 1 ? ! $fenced : $fenced;

        if (! $fenced && preg_match('/^###? (.+)$/', $line, $found) === 1) {
            if (str_starts_with($line, '###')) {
                unset($named[$group]);
            } else {
                $group = Str::slug($found[1]);
            }

            $slug = Str::slug($found[1]);
            $named[$slug] ??= [];
        } elseif (! $fenced && $slug !== null) {
            $term = null;

            if (preg_match('/^\|\s*([^|]+?)\s*\|/', $line, $row) === 1 && str_starts_with($previous, '|') && preg_match('/^[\s:-]+$/', $row[1]) !== 1) {
                $term = $row[1];
            } elseif (preg_match('/^\s*(?:[-*+]|\d+\.)\s+\*\*(.+?)\*\*/', $line, $row) === 1) {
                $term = $row[1];
            }

            if ($term !== null) {
                $named[$slug][] = mb_trim(str_replace(['`', '*'], '', $term));
            }
        }

        $previous = $line;
    }

    return $named;
}

it('Features serves a page for every section of FEATURES.md', function (): void {
    $slugs = expectedFeatureSlugs();

    expect($slugs)->toHaveCount(25)
        ->toContain('authentication', 'the-ux-layer', 'api-and-operations', 'ci-and-quality-gates', 'not-included');

    foreach ($slugs as $slug) {
        $this->get(route('features.show', $slug))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('features/show')
                ->where('section.slug', $slug));
    }
});

it('Features serves every line of FEATURES.md, so a group heading with sections holds no text of its own', function (): void {
    $hidden = [];
    $group = null;
    $fenced = false;

    foreach (file(base_path('FEATURES.md'), FILE_IGNORE_NEW_LINES) as $number => $line) {
        $fenced = preg_match('/^\s*(```|~~~)/', $line) === 1 ? ! $fenced : $fenced;

        if (! $fenced && preg_match('/^## (.+)$/', $line, $found) === 1) {
            $group = ['title' => $found[1], 'lines' => []];
        } elseif (! $fenced && str_starts_with($line, '### ')) {
            $hidden = $group === null || $group['lines'] === [] ? $hidden : [...$hidden, $group['title'].' (line '.$group['lines'][0].')'];
            $group = null;
        } elseif ($group !== null && mb_trim($line) !== '') {
            $group['lines'][] = $number + 1;
        }
    }

    expect($hidden)->toBe([]);
});

it('Features index lists every section under its group', function (): void {
    $this->get(route('features.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('features/index')
            ->has('groups', 5));
});

it('Features index lists every named feature of every area', function (): void {
    $expected = expectedNamedFeatures();
    $groups = $this->get(route('features.index'))->inertiaProps('groups');
    $items = collect($groups)->flatMap(fn (array $group): array => $group['items'])->keyBy('slug');

    expect($expected)->not->toBeEmpty()
        ->and($items->keys()->all())->toEqualCanonicalizing(array_keys($expected));

    foreach ($expected as $slug => $names) {
        expect(array_column($items[$slug]['features'], 'name'))->toBe($names, "features of {$slug}");
    }

    expect($expected['authentication'])->toContain('Passkeys', 'Magic link');
});

it('Features renders the authentication table as html', function (): void {
    expect($this->get(route('features.show', 'authentication'))->inertiaProps('section.html'))->toContain('<table');
});

it('Features links the neighbours and the group navigation', function (): void {
    $this->get(route('features.show', 'authentication'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('previous', null)
            ->where('next.slug', 'account-settings')
            ->has('groups', 5));

    $this->get(route('features.show', 'not-included'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('next', null)
            ->where('previous.slug', 'releases'));
});

it('Features shows the not-included section as Left out on purpose', function (): void {
    $this->get(route('features.show', 'not-included'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('section.title', 'Left out on purpose'));

    $this->withSession(['locale' => 'nl'])->get(route('features.show', 'not-included'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('section.title', 'Bewust weggelaten')
            ->where('section.slug', 'not-included'));
});

it('Features answers 404 for a slug that is not a section', function (string $slug): void {
    $this->get('/features/'.$slug)->assertNotFound();
})->with(['nope', '..%2F.env']);
