<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LoadDocPages;
use App\Actions\RenderDocPage;
use App\Data\RenderedDocPageData;
use Illuminate\Http\JsonResponse;

/**
 * The contextual help drawer's page: the same docs the public site serves, as
 * JSON. An unknown or superseded page is a 404.
 */
final readonly class HelpController
{
    public function show(string $section, string $page, LoadDocPages $docs, RenderDocPage $render): JsonResponse
    {
        $rendered = $render->handle($docs->handle(), $section, $page);

        abort_if(! $rendered instanceof RenderedDocPageData, 404);

        return response()->json($rendered);
    }
}
