<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Who may create an account: anyone, only people holding an invitation, or
 * people the platform admits from the waitlist.
 */
#[TypeScript]
enum SignupMode: string
{
    case Open = 'open';
    case InviteOnly = 'invite_only';
    case Waitlist = 'waitlist';
}
