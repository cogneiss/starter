<?php

declare(strict_types=1);

namespace App\Support\Legal;

final readonly class LegalPage
{
    public function __construct(
        public string $title,
        public string $description,
        public string $version,
        public string $body,
    ) {}
}
