<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One checkbox of the role editor. A permission the editor does not hold
 * themselves is shown but cannot be ticked, because a role editor grants only
 * what they hold.
 */
#[TypeScript('PermissionOption')]
final class PermissionOptionData extends Data
{
    public function __construct(
        public string $name,
        public string $label,
        public string $description,
        public bool $grantable,
    ) {}
}
