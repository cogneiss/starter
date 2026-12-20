<?php

declare(strict_types=1);

namespace App\Support\Site;

final readonly class DocPage
{
    public function __construct(
        public string $section,
        public string $slug,
        public string $title,
        public string $description,
        public string $body,
        public string $path,
    ) {}
}
