<?php

declare(strict_types=1);

namespace CcFixtures\Rules;

use Tests\PHPStan\CognitiveComplexity\AllowComplexity;

final class Overrides
{
    #[AllowComplexity(max: 8, reason: 'Legacy parser, split tracked in the roadmap.')]
    public function allowed(array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            if ($item > 1 && $total) {
                $total += $item;
            } elseif ($item < 0) {
                $total -= 1;
            } else {
                $total = 0;
            }
        }

        return $total;
    }

    #[AllowComplexity(max: 9, reason: "  \t")]
    public function blankReason(): void
    {
    }

    #[AllowComplexity(reason: 'Named arguments in reverse order, max equal to the limit.', max: 5)]
    public function useless(): void
    {
    }

    #[AllowComplexity(12, 'Positional arguments work too.')]
    public function positional(): void
    {
    }
}

final class ExceedsOverride
{
    #[AllowComplexity(max: 7, reason: 'Still too tangled for even this.')]
    public function exceeds(array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            foreach ($items as $other) {
                if ($item === $other) {
                    if ($item) {
                        ++$total;
                    }
                }
            }
        }

        return $total;
    }
}

#[AllowComplexity(max: 20, reason: 'Generated shape, one method per field.')]
final class ClassOverride
{
    public function a(int $x): void
    {
        if ($x > 1) {
        }
        if ($x > 2) {
        }
        if ($x > 3) {
        }
    }

    public function b(int $x): void
    {
        if ($x > 1) {
        }
        if ($x > 2) {
        }
        if ($x > 3) {
        }
    }

    public function c(int $x): void
    {
        if ($x > 1) {
        }
        if ($x > 2) {
        }
        if ($x > 3) {
        }
    }

    public function d(int $x): void
    {
        if ($x > 1) {
        }
        if ($x > 2) {
        }
        if ($x > 3) {
        }
    }

    public function e(int $x): void
    {
        if ($x > 1) {
        }
        if ($x > 2) {
        }
        if ($x > 3) {
        }
    }
}

#[AllowComplexity(max: 12, reason: 'Class limit is 12, so this adds nothing.')]
final class UselessClassOverride
{
}

#[AllowComplexity(max: 20, reason: 'A class override does not reach its methods.')]
final class ClassOverrideMethodOver
{
    public function tangled(array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            if ($item > 1 && $total) {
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

final class InvalidMax
{
    private const int BIG = 9;

    #[AllowComplexity(max: self::BIG, reason: 'A constant is not a literal.')]
    public function constant(): void
    {
    }

    #[AllowComplexity(max: -3, reason: 'Negative.')]
    public function negative(): void
    {
    }
}
