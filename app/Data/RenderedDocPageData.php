<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('RenderedDocPage')]
final class RenderedDocPageData extends Data
{
    public function __construct(
        public string $section,
        public string $slug,
        public string $title,
        public string $description,
        public string $html,
        public string $sourceUrl,
    ) {}
}
