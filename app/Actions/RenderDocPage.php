<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\RenderedDocPageData;
use App\Support\Site\DocPage;
use Illuminate\Support\Collection;

/**
 * One docs page, rendered: found by comparing the section and slug against the
 * pages that were loaded, never by building a path from them, so there is no
 * file to reach outside the docs folder.
 */
final readonly class RenderDocPage
{
    public function __construct(private RewriteDocLinks $links, private RenderMarkdown $markdown) {}

    /**
     * @param  Collection<int, DocPage>  $pages
     */
    public function handle(Collection $pages, string $section, string $page): ?RenderedDocPageData
    {
        $doc = $pages->first(fn (DocPage $doc): bool => $doc->section === $section && $doc->slug === $page);

        if (! $doc instanceof DocPage) {
            return null;
        }

        return new RenderedDocPageData(
            section: $doc->section,
            slug: $doc->slug,
            title: $doc->title,
            description: $doc->description,
            html: $this->markdown->handle($this->links->handle($doc->body, $doc->path, $pages)),
            sourceUrl: config()->string('site.repository_url').'/blob/main/'.$doc->path,
        );
    }
}
