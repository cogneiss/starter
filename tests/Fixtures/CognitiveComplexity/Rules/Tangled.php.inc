<?php

declare(strict_types=1);

namespace CcFixtures\Rules;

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

    public function calm(int $a): int
    {
        return $a > 1 ? 1 : 0;
    }
}

function tangledFunction(array $items): int
{
    $total = 0;
    foreach ($items as $item) {
        foreach ($items as $other) {
            if ($item === $other) {
                ++$total;
            }
        }
    }

    return $total;
}
