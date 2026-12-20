<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GroupDocPages;
use App\Actions\LoadDocPages;
use App\Actions\RenderDocPage;
use App\Data\RenderedDocPageData;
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
        RenderDocPage $render,
    ): Response {
        $pages = $docs->handle();
        $rendered = $render->handle($pages, $section, $page);

        abort_if(! $rendered instanceof RenderedDocPageData, 404);

        return Inertia::render('docs/show', [
            'page' => $rendered,
            'sections' => $sections->handle($pages),
        ]);
    }
}
