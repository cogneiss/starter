<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('LegalPage')]
final class LegalPageData extends Data
{
    public function __construct(
        public string $title,
        public string $description,
        public string $version,
        public string $html,
    ) {}
}
