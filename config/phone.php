<?php

declare(strict_types=1);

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

];
