<?php

declare(strict_types=1);

namespace App\Support\Legal;

use App\Enums\LegalDocument;

final readonly class LegalPage
{
    public function __construct(
        public LegalDocument $document,
        public string $title,
        public string $description,
        public string $version,
        public string $body,
    ) {}
}
