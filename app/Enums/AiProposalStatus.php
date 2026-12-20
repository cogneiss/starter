<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where a proposal stands. It is derived from the token's own columns, never
 * stored: a spent token is confirmed, an unspent one past its expiry is expired.
 */
#[TypeScript('AiProposalStatus')]
enum AiProposalStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Expired = 'expired';
}
