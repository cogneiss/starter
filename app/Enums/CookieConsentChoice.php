<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a visitor answered to the cookie banner, as stored in the
 * `cookie_consent` cookie.
 */
#[TypeScript]
enum CookieConsentChoice: string
{
    case Granted = 'granted';
    case Denied = 'denied';
}
