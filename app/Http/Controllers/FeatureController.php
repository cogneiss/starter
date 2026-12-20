<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GroupFeatureSections;
use App\Actions\InjectFeatureAnchors;
use App\Actions\LoadDocPages;
use App\Actions\LoadFeatureSections;
use App\Actions\RenderMarkdown;
use App\Actions\RewriteDocLinks;
use App\Support\Site\FeatureSection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The feature pages, one per section of FEATURES.md. A page is found by
 * comparing the slug against the sections that were loaded, never by building
 * a path from it.
 */
final readonly class FeatureController
{
    public function index(LoadFeatureSections $features, GroupFeatureSections $groups): Response
    {
        return Inertia::render('features/index', [
            'groups' => $groups->handle($features->handle()),
        ]);
    }

    public function show(
        string $slug,
        LoadFeatureSections $features,
        LoadDocPages $docs,
        GroupFeatureSections $groups,
        RewriteDocLinks $links,
        RenderMarkdown $markdown,
        InjectFeatureAnchors $anchors,
    ): Response {
        $sections = $features->handle()->values();
        $position = $sections->search(fn (FeatureSection $section): bool => $section->slug === $slug);

        abort_if($position === false, 404);

        $section = $sections[$position];

        return Inertia::render('features/show', [
            'section' => [
                'slug' => $section->slug,
                'title' => $section->title,
                'group' => $section->group,
                'html' => $anchors->handle(
                    $markdown->handle($links->handle($section->body, 'FEATURES.md', $docs->handle())),
                    $section->features,
                ),
            ],
            'groups' => $groups->handle($sections),
            'previous' => $this->neighbour($sections[$position - 1] ?? null),
            'next' => $this->neighbour($sections[$position + 1] ?? null),
        ]);
    }

    /**
     * @return array{slug: string, title: string}|null
     */
    private function neighbour(?FeatureSection $section): ?array
    {
        return $section instanceof FeatureSection ? ['slug' => $section->slug, 'title' => $section->title] : null;
    }
}
