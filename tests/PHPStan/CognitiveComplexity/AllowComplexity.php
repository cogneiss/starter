<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use Attribute;

/**
 * Raises the cognitive complexity limit for the one symbol it sits on. The rules
 * match it by this class's full name as the parser resolves it, so production code
 * never needs the class to exist at runtime; it is here for the IDE and for type
 * checking. A same-named attribute from another namespace does nothing.
 *
 * Both arguments must be literals (`max` a non-negative integer): the rules read
 * them from the syntax tree.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class AllowComplexity
{
    public function __construct(public int $max, public string $reason) {}
}
