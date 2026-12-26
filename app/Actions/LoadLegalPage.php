<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\LegalDocument;
use App\Support\Legal\LegalPage;
use Illuminate\Support\Facades\File;
use LogicException;

final readonly class LoadLegalPage
{
    public function __construct(private ParseFrontMatter $frontMatter) {}

    /**
     * Unlike the blog, a bad file is never skipped: an acceptance row names the
     * version it was made against, so signup cannot run without a valid file.
     *
     * @throws LogicException when the file, its front matter, title or version is missing
     */
    public function handle(LegalDocument $document): LegalPage
    {
        $file = config()->string('site.legal_path').'/'.$document->value.'.md';

        throw_unless(File::isFile($file), LogicException::class, "The legal document {$file} is missing.");

        $parsed = $this->frontMatter->handle(File::get($file));

        throw_if($parsed === null, LogicException::class, "The legal document {$file} has no valid front matter.");

        [$meta, $body] = $parsed;

        $title = $meta['title'] ?? null;
        $version = $meta['version'] ?? null;

        throw_unless(is_string($title) && $title !== '', LogicException::class, "The legal document {$file} has no title.");
        throw_unless(is_string($version) && $version !== '', LogicException::class, "The legal document {$file} needs a quoted string version.");

        return new LegalPage(
            document: $document,
            title: $title,
            description: is_string($meta['description'] ?? null) ? $meta['description'] : '',
            version: $version,
            body: $body,
        );
    }
}
