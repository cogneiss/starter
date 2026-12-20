<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

final readonly class Score
{
    /**
     * @param  list<Contributor>  $contributors
     */
    public function __construct(public int $total, public array $contributors) {}

    /**
     * @return list<Contributor>
     */
    public function biggest(int $count = 3): array
    {
        $sorted = $this->contributors;
        usort($sorted, static fn (Contributor $a, Contributor $b): int => [$b->points, $a->line] <=> [$a->points, $b->line]);

        return array_slice($sorted, 0, $count);
    }

    public function explain(int $count = 3): string
    {
        return 'Biggest contributors: '.implode(', ', array_map(
            static fn (Contributor $contributor): string => $contributor->describe(),
            $this->biggest($count),
        )).'.';
    }
}
