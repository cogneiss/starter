<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use PHPStan\Rules\IdentifierRuleError;

final readonly class Resolved
{
    /**
     * @param  list<IdentifierRuleError>  $errors
     */
    public function __construct(public int $limit, public array $errors = []) {}
}
