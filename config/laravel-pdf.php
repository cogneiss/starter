<?php

declare(strict_types=1);

/*
 * The package default driver is browsershot, which needs Node and Chromium on
 * the server, so this file picks dompdf (pure PHP). The config merge is
 * shallow: list only the drivers this app uses.
 */
return [
    'driver' => env('LARAVEL_PDF_DRIVER', 'dompdf'),

    'dompdf' => [
        // Remote loading stays off: with it on, a rendered URL is an SSRF.
        'is_remote_enabled' => false,
        'font_cache' => storage_path('framework/cache'),
    ],
];
