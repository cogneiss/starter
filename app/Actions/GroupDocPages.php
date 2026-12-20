<?php

declare(strict_types=1);

namespace App\Actions;

use App\Support\Site\DocPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final readonly class GroupDocPages
{
    /**
     * The pages grouped by section in the order they were loaded, each with the
     * section's translated label. `$limit` keeps the first pages of a section.
     *
     * @param  Collection<int, DocPage>  $pages
     * @return list<array{section: string, label: string, pages: list<array{slug: string, title: string, description: string}>}>
     */
    public function handle(Collection $pages, ?int $limit = null): array
    {
        $sections = [];
        $counts = [];

        foreach ($pages as $page) {
            $counts[$page->section] = ($counts[$page->section] ?? 0) + 1;

            if ($limit !== null && $counts[$page->section] > $limit) {
                continue;
            }

            $sections[$page->section] ??= ['section' => $page->section, 'label' => $this->label($page->section), 'pages' => []];
            $sections[$page->section]['pages'][] = [
                'slug' => $page->slug,
                'title' => $page->title,
                'description' => $page->description,
            ];
        }

        return array_values($sections);
    }

    private function label(string $section): string
    {
        $key = 'ui.site.docs_section_'.str_replace('-', '_', $section);

        return __($key) === $key ? Str::headline($section) : __($key);
    }
}
