<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use PhpParser\Node\Arg;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Turns the configured limit and any `#[AllowComplexity]` on the symbol into the
 * limit that applies, plus the errors for a malformed or pointless override.
 */
final class LimitResolver
{
    /**
     * @param  array<AttributeGroup>  $attributeGroups
     */
    public function resolve(array $attributeGroups, int $configured, string $symbol): Resolved
    {
        foreach ($attributeGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($attribute->name->toString() === AllowComplexity::class) {
                    return $this->fromAttribute($attribute->args, $attribute->getStartLine(), $configured, $symbol);
                }
            }
        }

        return new Resolved($configured);
    }

    /**
     * @param  array<Arg>  $args
     */
    private function fromAttribute(array $args, int $line, int $configured, string $symbol): Resolved
    {
        $max = $this->literal($args, 0, 'max');
        $reason = $this->literal($args, 1, 'reason');
        $errors = [];

        if (! is_string($reason) || mb_trim($reason) === '') {
            $errors[] = $this->error(Identifier::OverrideMissingReason, sprintf('#[AllowComplexity] on "%s" needs a non-empty literal reason.', $symbol), $line);
        }

        if (! is_int($max) || $max < 0) {
            $errors[] = $this->error(Identifier::OverrideInvalidMax, sprintf('#[AllowComplexity] on "%s" needs a literal, non-negative integer max.', $symbol), $line);

            return new Resolved($configured, $errors);
        }

        if ($max <= $configured) {
            $errors[] = $this->error(Identifier::UselessOverride, sprintf('#[AllowComplexity(max: %d)] on "%s" is useless: the limit is already %d. Remove it.', $max, $symbol, $configured), $line);
        }

        return new Resolved(max($max, $configured), $errors);
    }

    /**
     * @param  array<Arg>  $args
     */
    private function literal(array $args, int $position, string $name): int|string|null
    {
        foreach ($args as $index => $arg) {
            $matches = $arg->name === null ? $index === $position : $arg->name->toString() === $name;

            if ($matches && ($arg->value instanceof Int_ || $arg->value instanceof String_)) {
                return $arg->value->value;
            }
        }

        return null;
    }

    private function error(Identifier $identifier, string $message, int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier($identifier->value)->line($line)->build();
    }
}
