<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('DomainPurpose')]
enum DomainPurpose: string
{
    case Email = 'email';
    case Host = 'host';
}
