<?php

declare(strict_types=1);

use Illuminate\Support\Str;

const NOT_INCLUDED_RECIPES = [
    'wiki/operations/custom-domains.md#certificates',
    'wiki/domains/auth-drivers.md#brokered-sso-driver',
    'wiki/operations/ops-billing.md#tax-beyond-stripe-tax',
    'wiki/operations/hosting.md#backups',
];

/**
 * The table rows under each `####` heading of the "Not included" section of
 * FEATURES.md, without header and separator rows.
 *
 * @return array<string, list<list<string>>>
 */
function notIncludedRows(): array
{
    $rows = [];
    $inSection = false;
    $heading = '';
    $table = 0;

    foreach (file(base_path('FEATURES.md'), FILE_IGNORE_NEW_LINES) as $line) {
        if (str_starts_with($line, '## ')) {
            $inSection = str_starts_with($line, '## Not included');
        }

        if (! $inSection) {
            continue;
        }

        if (str_starts_with($line, '#### ')) {
            $heading = mb_substr($line, 5);
        }

        $table = str_starts_with($line, '|') ? $table + 1 : 0;

        // The first two lines of a table are its header and separator.
        if ($table > 2) {
            $rows[$heading][] = array_map(mb_trim(...), explode('|', mb_trim($line, '|')));
        }
    }

    return $rows;
}

function notIncludedTerm(string $cell): string
{
    return mb_trim(str_replace(['`', '*'], '', $cell));
}

/**
 * @param  list<string>  $terms
 * @return list<string>
 */
function termsMissingFrom(array $terms, string $wiki): array
{
    $text = str_replace(['`', '*'], '', $wiki);

    return array_values(array_filter($terms, fn (string $term): bool => ! str_contains($text, $term)));
}

it('every not-included term appears in the wiki decision page', function (): void {
    $terms = collect(notIncludedRows())->flatten(1)->map(fn (array $row): string => notIncludedTerm($row[0]))->all();

    expect($terms)->not->toBeEmpty()
        ->and(termsMissingFrom($terms, (string) file_get_contents(base_path('wiki/decisions/not-included.md'))))->toBe([]);
});

it('a term missing from the wiki is reported', function (): void {
    expect(termsMissingFrom(['Filament', 'A thing nobody wrote down'], 'Filament is `absent`.'))
        ->toBe(['A thing nobody wrote down']);
});

it('the four recipes link their wiki sections', function (): void {
    $recipes = notIncludedRows()['Recipes'] ?? [];

    expect($recipes)->toHaveCount(4);

    $links = array_map(
        fn (array $row): array => array_values(array_filter(
            NOT_INCLUDED_RECIPES,
            fn (string $link): bool => str_contains(implode('|', $row), $link),
        )),
        $recipes,
    );

    expect(array_map(count(...), $links))->toBe([1, 1, 1, 1])
        ->and(array_merge(...$links))->toEqualCanonicalizing(NOT_INCLUDED_RECIPES);
});

it('every recipe section exists', function (): void {
    foreach (NOT_INCLUDED_RECIPES as $link) {
        [$file, $fragment] = explode('#', $link);

        preg_match_all('/^#{1,6} (.+)$/m', (string) file_get_contents(base_path($file)), $headings);

        expect(array_map(fn (string $heading): string => Str::slug($heading), $headings[1]))
            ->toContain($fragment);
    }
});

it('recipe topics sit only under recipes', function (): void {
    $terms = collect(notIncludedRows())->except('Recipes')->flatten(1)
        ->map(fn (array $row): string => notIncludedTerm($row[0]));

    expect($terms)->not->toBeEmpty()
        ->and($terms->filter(fn (string $term): bool => Str::contains($term, ['TLS', 'SSO', 'SAML', 'Backup']))->values()->all())
        ->toBe([]);
});

it('the not-included page shows the three lists', function (): void {
    $response = $this->get(route('features.show', 'not-included'))->assertOk();

    foreach (['Non-goals', 'Recipes', 'Optional layers', '--no-billing'] as $text) {
        $response->assertSee($text, false);
    }
});
