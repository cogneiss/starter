<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Disposable email blocking
|--------------------------------------------------------------------------
|
| Throwaway inbox domains refused when an account, a waitlist entry or an
| invitation is created and when a person changes their address. A platform
| admin can unblock a domain or one address under the platform settings.
|
| Known limit: a curated list misses new throwaway domains. The upgrade path
| is a maintained list package.
|
*/

return [
    'enabled' => (bool) env('EMAIL_BLOCKING_ENABLED', true),

    'domains' => [
        '10minutemail.com',
        'dispostable.com',
        'emailondeck.com',
        'fakeinbox.com',
        'getnada.com',
        'grr.la',
        'guerrillamail.biz',
        'guerrillamail.com',
        'guerrillamail.de',
        'guerrillamail.net',
        'guerrillamail.org',
        'maildrop.cc',
        'mailinator.com',
        'mailnesia.com',
        'mintemail.com',
        'moakt.com',
        'mohmal.com',
        'sharklasers.com',
        'spamgourmet.com',
        'temp-mail.org',
        'tempmail.com',
        'throwawaymail.com',
        'trashmail.com',
        'yopmail.com',
        'yopmail.fr',
    ],
];
