<?php

declare(strict_types=1);

/**
 * The links in one page's rendered html.
 *
 * @return list<string>
 */
function siteHrefs(string $html): array
{
    preg_match_all('/href="([^"]*)"/', $html, $found);

    return array_map(html_entity_decode(...), $found[1]);
}

/**
 * The rendered html of every features and docs page, keyed by its url.
 *
 * @return array<string, string>
 */
function siteHtml(): array
{
    $pages = [];

    foreach (expectedFeatureSlugs() as $slug) {
        $pages['/features/'.$slug] = test()->get('/features/'.$slug)->inertiaProps('section.html');
    }

    foreach (expectedDocPages() as $page) {
        $pages['/docs/'.$page] = test()->get('/docs/'.$page)->inertiaProps('page.html');
    }

    return $pages;
}

it('Site links on every features and docs page resolve', function (): void {
    $repository = config('site.repository_url');
    $checked = [];

    foreach (siteHtml() as $url => $html) {
        foreach (siteHrefs($html) as $href) {
            $path = preg_replace('/[#?].*$/', '', $href);

            if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
                $checked[$path] ??= $this->get($path)->getStatusCode();

                expect($checked[$path])->toBe(200, "{$url} links to {$href}");
            } elseif (str_starts_with($href, $repository)) {
                expect($href)->toStartWith($repository.'/blob/main/')
                    ->and(file_exists(base_path(mb_substr($path, mb_strlen($repository.'/blob/main/')))))->toBeTrue("{$url} links to {$href}");
            }
        }
    }

    expect($checked)->not->toBeEmpty();
});

it('Site pages leave no wikilink or markdown file link behind', function (): void {
    foreach (siteHtml() as $url => $html) {
        expect($html)->not->toContain('[[', "{$url} has a wikilink");

        foreach (siteHrefs($html) as $href) {
            expect(preg_replace('/[#?].*$/', '', $href))->not->toEndWith('.md', "{$url} links to {$href}");
        }
    }
});

it('Every named feature chip links to an anchor that exists on its page', function (): void {
    $groups = $this->get(route('features.index'))->inertiaProps('groups');
    $checked = 0;

    foreach ($groups as $group) {
        foreach ($group['items'] as $item) {
            $url = route('features.show', $item['slug'], false);
            $html = $this->get($url)->inertiaProps('section.html');

            foreach ($item['features'] as $feature) {
                expect(str_contains($html, 'id="'.$feature['anchor'].'"'))->toBeTrue("{$url}#{$feature['anchor']}");
                $checked++;
            }
        }
    }

    expect($checked)->toBeGreaterThan(50);
});
