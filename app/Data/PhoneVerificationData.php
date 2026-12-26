<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('PhoneVerification')]
final class PhoneVerificationData extends Data
{
    public function __construct(
        public bool $verified,
        public bool $code_pending,
    ) {}
}
