<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A role on the security page and whether its holders need two-factor.
 */
#[TypeScript('TwoFactorRole')]
final class TwoFactorRoleData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $required,
    ) {}
}
