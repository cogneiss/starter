<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GroupDocPages;
use App\Actions\LoadDocPages;
use App\Actions\RenderMarkdown;
use App\Actions\RewriteDocLinks;
use App\Support\Site\DocPage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The developer docs, rendered from the wiki. A page is found by comparing the
 * section and slug against the pages that were loaded, never by building a
 * path from them, so there is no file to reach outside the docs folder.
 */
final readonly class DocController
{
    public function index(LoadDocPages $docs, GroupDocPages $sections): Response
    {
        return Inertia::render('docs/index', [
            'sections' => $sections->handle($docs->handle()),
        ]);
    }

    public function show(
        string $section,
        string $page,
        LoadDocPages $docs,
        GroupDocPages $sections,
        RewriteDocLinks $links,
        RenderMarkdown $markdown,
    ): Response {
        $pages = $docs->handle();
        $doc = $pages->first(fn (DocPage $doc): bool => $doc->section === $section && $doc->slug === $page);

        abort_unless($doc instanceof DocPage, 404);

        return Inertia::render('docs/show', [
            'page' => [
                'section' => $doc->section,
                'slug' => $doc->slug,
                'title' => $doc->title,
                'description' => $doc->description,
                'html' => $markdown->handle($links->handle($doc->body, $doc->path, $pages)),
                'sourceUrl' => config()->string('site.repository_url').'/blob/main/'.$doc->path,
            ],
            'sections' => $sections->handle($pages),
        ]);
    }
}
