<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('OrganizationIpRange')]
final class OrganizationIpRangeData extends Data
{
    public function __construct(
        public string $cidr,
        public ?string $label,
    ) {}
}
