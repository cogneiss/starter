<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

final readonly class Contributor
{
    public function __construct(
        public string $construct,
        public int $line,
        public int $points,
        public bool $nested = false,
    ) {}

    public function describe(): string
    {
        return sprintf('%s%s (line %d, +%d)', $this->nested ? 'nested ' : '', $this->construct, $this->line, $this->points);
    }
}
