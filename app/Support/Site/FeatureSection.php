<?php

declare(strict_types=1);

namespace App\Support\Site;

final readonly class FeatureSection
{
    /**
     * @param  list<array{name: string, anchor: string}>  $features
     */
    public function __construct(
        public string $slug,
        public string $group,
        public string $title,
        public string $summary,
        public string $body,
        public array $features,
    ) {}
}
