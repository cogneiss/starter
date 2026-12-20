<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

enum Identifier: string
{
    case FunctionLike = 'cognitiveComplexity.function';
    case ClassLike = 'cognitiveComplexity.class';
    case OverrideMissingReason = 'cognitiveComplexity.overrideMissingReason';
    case OverrideInvalidMax = 'cognitiveComplexity.overrideInvalidMax';
    case UselessOverride = 'cognitiveComplexity.uselessOverride';
}
