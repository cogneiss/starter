<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How a token's last day of traffic reads. A rating blocks nothing: it is a
 * prompt for a person to take a look.
 */
#[TypeScript('ActivityRisk')]
enum ActivityRisk: string
{
    case Ok = 'ok';
    case Watch = 'watch';
    case Suspicious = 'suspicious';
}
