<?php

declare(strict_types=1);

namespace App\Actions;

use App\Support\Site\DocPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use LogicException;

final readonly class LoadDocPages
{
    public const array SECTIONS = ['getting-started', 'features', 'architecture', 'domains', 'operations', 'decisions'];

    private const int DESCRIPTION_LIMIT = 200;

    public function __construct(private ParseFrontMatter $frontMatter) {}

    /**
     * Every wiki page one folder deep, plus SETUP.md as getting-started/setup.
     * The audit folder, the wiki index and superseded pages stay out.
     *
     * Known limit: no cache, so every request parses every file. The upgrade
     * path is a cache keyed on the files' mtimes with a finite TTL.
     *
     * @return Collection<int, DocPage>
     */
    public function handle(): Collection
    {
        $pages = [];

        foreach (array_filter(File::glob(config()->string('site.docs_path').'/*/*.md'), is_string(...)) as $file) {
            $section = basename(dirname($file));

            if ($section === '_meta') {
                continue;
            }

            $page = $this->wikiPage($file, $section);

            if ($page instanceof DocPage) {
                $pages[] = $page;
            }
        }

        $setup = config()->string('site.setup_path');

        if (File::exists($setup)) {
            $pages[] = $this->page('getting-started', 'setup', __('ui.site.setup_title'), [], File::get($setup), $setup);
        }

        return $this->unique($pages)
            ->sortBy([
                fn (DocPage $a, DocPage $b): int => $this->rank($a->section) <=> $this->rank($b->section),
                fn (DocPage $a, DocPage $b): int => strcasecmp($a->title, $b->title),
            ])
            ->values();
    }

    private function wikiPage(string $file, string $section): ?DocPage
    {
        $contents = File::get($file);
        $parsed = $this->frontMatter->handle($contents);
        [$meta, $body] = $parsed ?? [[], $contents];

        if (($meta['status'] ?? null) === 'superseded') {
            return null;
        }

        $title = is_string($meta['title'] ?? null) ? $meta['title'] : null;
        $slug = pathinfo($file, PATHINFO_FILENAME);

        if (preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
            return null;
        }

        return $this->page($section, $slug, $title, $meta, $body, $file);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function page(string $section, string $slug, ?string $title, array $meta, string $contents, string $file): DocPage
    {
        $heading = null;

        $body = preg_replace_callback('/^# (.+?)\s*$/m', function (array $found) use (&$heading): string {
            $heading = $found[1];

            return '';
        }, $contents, 1) ?? $contents;

        $body = mb_trim($body);

        return new DocPage(
            section: $section,
            slug: $slug,
            title: $title ?? $heading ?? Str::headline($slug),
            description: is_string($meta['description'] ?? null) ? $meta['description'] : $this->firstProse($body),
            body: $body,
            path: mb_ltrim(Str::after($file, base_path()), '/'),
        );
    }

    private function firstProse(string $body): string
    {
        foreach (explode("\n", str_replace("\r", '', $body)) as $line) {
            $line = mb_trim($line);

            if ($line === '' || preg_match('/^(#|\||```|~~~|-|\*|\d+\.|>|<)/', $line) === 1) {
                continue;
            }

            $text = preg_replace(['/\[\[[^\]|]*\|([^\]]*)\]\]/', '/\[\[([^\]]*)\]\]/', '/\[([^\]]*)\]\([^)]*\)/'], '$1', $line) ?? $line;

            return Str::limit(str_replace(['`', '**', '__'], '', $text), self::DESCRIPTION_LIMIT);
        }

        return '';
    }

    /**
     * @param  list<DocPage>  $pages
     * @return Collection<int, DocPage>
     */
    private function unique(array $pages): Collection
    {
        $seen = [];

        foreach ($pages as $page) {
            $key = $page->section.'/'.$page->slug;

            throw_if(isset($seen[$key]), LogicException::class, "Duplicate docs page [{$key}].");

            $seen[$key] = true;
        }

        return collect($pages);
    }

    private function rank(string $section): int
    {
        $index = array_search($section, self::SECTIONS, true);

        return $index === false ? count(self::SECTIONS) : $index;
    }
}
