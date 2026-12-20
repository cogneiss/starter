<?php

declare(strict_types=1);

namespace App\Actions;

use App\Support\Site\FeatureSection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use LogicException;

final readonly class LoadFeatureSections
{
    private const int SUMMARY_LIMIT = 180;

    public function __construct(private ExtractNamedFeatures $named) {}

    /**
     * One section per `###` heading of FEATURES.md, plus one per `##` heading
     * that has no `###` under it. Known limit: every request reads and parses
     * the file; the upgrade path is a cache keyed on its mtime with a finite
     * TTL.
     *
     * @return Collection<int, FeatureSection>
     */
    public function handle(): Collection
    {
        $path = config()->string('site.features_path');

        if (! File::exists($path)) {
            return collect();
        }

        return $this->build($this->split(explode("\n", str_replace("\r", '', File::get($path)))));
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{group: string, title: string, lines: list<string>, own: bool}>
     */
    private function split(array $lines): array
    {
        $sections = [];
        $group = '';
        $current = null;
        $inFence = false;

        foreach ($lines as $line) {
            $inFence = preg_match('/^\s*(```|~~~)/', $line) === 1 ? ! $inFence : $inFence;
            $heading = $inFence ? null : $this->heading($line);

            if ($heading === null) {
                $current = $this->withLine($current, $line);

                continue;
            }

            $group = $heading['level'] === '##' ? $heading['title'] : $group;

            if ($current !== null && (! $current['own'] || $heading['level'] !== '###')) {
                $sections[] = $current;
            }

            $current = $this->section($group, $heading['title'], $heading['level'] === '##');
        }

        return $current === null ? $sections : [...$sections, $current];
    }

    /**
     * @return array{group: string, title: string, lines: list<string>, own: bool}
     */
    private function section(string $group, string $title, bool $own): array
    {
        return ['group' => $group, 'title' => $title, 'lines' => [], 'own' => $own];
    }

    /**
     * @param  array{group: string, title: string, lines: list<string>, own: bool}|null  $section
     * @return array{group: string, title: string, lines: list<string>, own: bool}|null
     */
    private function withLine(?array $section, string $line): ?array
    {
        if ($section !== null) {
            $section['lines'][] = $line;
        }

        return $section;
    }

    /**
     * @return array{level: string, title: string}|null
     */
    private function heading(string $line): ?array
    {
        if (preg_match('/^(##|###) (.+?)\s*$/', $line, $found) !== 1) {
            return null;
        }

        return ['level' => $found[1], 'title' => $this->plain($found[2])];
    }

    /**
     * @param  list<array{group: string, title: string, lines: list<string>, own: bool}>  $raw
     * @return Collection<int, FeatureSection>
     */
    private function build(array $raw): Collection
    {
        $slugs = [];
        $sections = [];

        foreach ($raw as $item) {
            $slug = Str::slug($item['title']);

            if (preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
                continue;
            }

            throw_if(isset($slugs[$slug]), LogicException::class, "Duplicate feature slug [{$slug}].");

            $slugs[$slug] = true;
            $body = mb_trim(implode("\n", $item['lines']));

            $sections[] = new FeatureSection($slug, $item['group'], $this->displayTitle($slug, $item['title']), $this->summary($body), $body, $this->named->handle($body));
        }

        return collect($sections);
    }

    /**
     * The site may show a section under another name than its heading in
     * FEATURES.md; the slug stays the one the heading makes.
     */
    private function displayTitle(string $slug, string $heading): string
    {
        $key = 'ui.site.section_titles.'.$slug;

        return Lang::has($key) ? __($key) : $heading;
    }

    private function summary(string $body): string
    {
        $block = preg_replace('/\R\s*\R.*$/s', '', $body) ?? $body;
        $lines = array_map(trim(...), explode("\n", str_replace("\r", '', $block)));

        if (str_starts_with($lines[0], '|')) {
            $cells = array_map(trim(...), explode('|', mb_trim($lines[2] ?? $lines[0], '|')));

            return Str::limit($this->plain($cells[0].': '.($cells[1] ?? '')), self::SUMMARY_LIMIT);
        }

        $first = preg_replace('/^(?:[-*+]|\d+\.|>)\s+/', '', $lines[0]) ?? $lines[0];

        return Str::limit($this->plain(implode(' ', [$first, ...array_slice($lines, 1)])), self::SUMMARY_LIMIT);
    }

    private function plain(string $markdown): string
    {
        $text = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/', '$1', $markdown) ?? $markdown;

        return mb_trim(str_replace(['`', '**', '__', '*'], '', $text));
    }
}
