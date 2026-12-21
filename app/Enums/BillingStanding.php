<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How an organization stands with its payments. Good and Grace change nothing
 * for the person using the app; Restricted makes it read-only.
 */
#[TypeScript('BillingStanding')]
enum BillingStanding: string
{
    case Good = 'good';
    case Grace = 'grace';
    case Restricted = 'restricted';
}
