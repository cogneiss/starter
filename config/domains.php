<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Verification Record
    |--------------------------------------------------------------------------
    |
    | An organization proves it controls a name by publishing a TXT record
    | "starter-verify=<token>" at "<txt_prefix>.<name>".
    |
    */

    'txt_prefix' => '_starter-verify',

    /*
    |--------------------------------------------------------------------------
    | Public Email Providers
    |--------------------------------------------------------------------------
    |
    | Names that can never be claimed for email join: anyone can hold an address
    | there, so a "verified" claim would admit strangers.
    |
    */

    'public_email_providers' => [
        'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com',
        'yahoo.com', 'ymail.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'proton.me',
        'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com', 'zoho.com', 'yandex.com', 'fastmail.com',
    ],

    /*
    |--------------------------------------------------------------------------
    | Recheck
    |--------------------------------------------------------------------------
    |
    | Consecutive daily rechecks that may miss the record before a verified
    | name loses its verification.
    |
    */

    'recheck_max_failures' => 3,

    /*
    |--------------------------------------------------------------------------
    | Verify Rate Limit
    |--------------------------------------------------------------------------
    |
    | Verification attempts per organization per hour.
    |
    */

    'verify_attempts_per_hour' => 10,

];
