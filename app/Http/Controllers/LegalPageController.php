<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LoadLegalPage;
use App\Actions\RenderMarkdown;
use App\Data\LegalPageData;
use App\Enums\LegalDocument;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public terms and privacy pages. The enum binding makes any other value a
 * 404, so no request value ever reaches a file path.
 */
final readonly class LegalPageController
{
    public function show(LegalDocument $document, LoadLegalPage $pages, RenderMarkdown $markdown): Response
    {
        $page = $pages->handle($document);

        return Inertia::render('legal/show', [
            'page' => new LegalPageData($page->title, $page->description, $page->version, $markdown->handle($page->body)),
        ]);
    }
}
