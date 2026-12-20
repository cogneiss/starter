<?php

declare(strict_types=1);

namespace CcFixtures\Foreign;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final class AllowComplexity
{
    public function __construct(public int $max, public string $reason) {}
}

final class Impostor
{
    #[AllowComplexity(max: 9, reason: 'Same short name, different class: must not raise the limit.')]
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
}
