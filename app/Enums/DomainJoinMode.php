<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('DomainJoinMode')]
enum DomainJoinMode: string
{
    case Auto = 'auto';
    case Request = 'request';
}
