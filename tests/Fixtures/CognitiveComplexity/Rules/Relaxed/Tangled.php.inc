<?php

declare(strict_types=1);

namespace CcFixtures\Rules\Relaxed;

use Tests\PHPStan\CognitiveComplexity\AllowComplexity;

final class Tangled
{
    public function run(array $items, bool $flag): int
    {
        $total = 0;
        foreach ($items as $item) {
            if ($item > 1 && $flag) {
                $total += $item;
            } elseif ($item < 0) {
                $total -= 1;
            } else {
                $total = 0;
            }
        }

        return $total;
    }

    #[AllowComplexity(max: 10, reason: 'Below the path limit of 12, so it is useless here.')]
    public function pathAwareUseless(): void
    {
    }
}
