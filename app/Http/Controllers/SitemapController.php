<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LoadBlogPosts;
use App\Actions\LoadDocPages;
use App\Actions\LoadFeatureSections;
use App\Enums\LegalDocument;
use Illuminate\Http\Response;

/**
 * The public pages, and only those: nothing behind a sign-in or in the admin
 * area belongs in a sitemap.
 */
final readonly class SitemapController
{
    public function __invoke(LoadBlogPosts $posts, LoadFeatureSections $features, LoadDocPages $docs): Response
    {
        $all = $posts->handle();

        $pages = [
            ['loc' => route('home'), 'lastmod' => null],
            ['loc' => route('blog.index'), 'lastmod' => $all->first()?->date],
            ['loc' => route('changelog'), 'lastmod' => null],
        ];

        foreach ($all as $post) {
            $pages[] = ['loc' => route('blog.show', $post->slug), 'lastmod' => $post->date];
        }

        $pages[] = ['loc' => route('features.index'), 'lastmod' => null];

        foreach ($features->handle() as $feature) {
            $pages[] = ['loc' => route('features.show', $feature->slug), 'lastmod' => null];
        }

        $pages[] = ['loc' => route('docs.index'), 'lastmod' => null];

        foreach ($docs->handle() as $doc) {
            $pages[] = ['loc' => route('docs.show', ['section' => $doc->section, 'page' => $doc->slug]), 'lastmod' => null];
        }

        foreach (LegalDocument::cases() as $document) {
            $pages[] = ['loc' => route('legal.show', $document), 'lastmod' => null];
        }

        if (config()->boolean('billing.enabled')) {
            $pages[] = ['loc' => route('pricing'), 'lastmod' => null];
        }

        // The declaration is prepended here because Blade cannot compile a
        // template that opens with an XML prolog.
        return response(
            '<?xml version="1.0" encoding="UTF-8"?>'."\n".view('sitemap', ['pages' => $pages])->render(),
            headers: ['Content-Type' => 'application/xml'],
        );
    }
}
