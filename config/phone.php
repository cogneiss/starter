<?php

declare(strict_types=1);

use App\Support\Sms\LogSmsSender;

return [

    /*
    |--------------------------------------------------------------------------
    | Default country
    |--------------------------------------------------------------------------
    |
    | An ISO 3166-1 alpha-2 code. Blank means a number must start with "+" and
    | its country code. When set, a national number of that country is accepted
    | too, and an international number of any country still is.
    |
    */

    'default_country' => mb_strtoupper((string) env('PHONE_DEFAULT_COUNTRY', '')),

    /*
    |--------------------------------------------------------------------------
    | Verification by texted code
    |--------------------------------------------------------------------------
    |
    | Off by default. The only driver writes the code to the log, and it
    | reports itself unavailable in production. The caps are on the platform's
    | SMS bill; the IP cap is 20 because an office shares one address.
    |
    */

    'verification' => [
        'enabled' => (bool) env('PHONE_VERIFICATION_ENABLED', false),
        'driver' => filled(env('PHONE_VERIFICATION_DRIVER')) ? env('PHONE_VERIFICATION_DRIVER') : 'log',
        'drivers' => ['log' => LogSmsSender::class],
        'code_minutes' => 10,
        'max_attempts' => 5,
        'resend_seconds' => 60,
        'max_sends_per_number_per_hour' => 3,
        'max_sends_per_ip_per_day' => 20,
        'max_sends_per_day' => ($cap = (int) env('PHONE_VERIFICATION_DAILY_CAP')) > 0 ? $cap : 200,
    ],

];
