<?php

declare(strict_types=1);

use App\Support\Scanners\ClamAvScanner;
use App\Support\Scanners\NullScanner;

return [
    /**
     * Which scanner an upload is handed to before it can be promoted. The
     * default accepts everything and says so loudly; point this at `clamav` on
     * anything that takes files from people you do not know.
     */
    'scanner' => filled(env('UPLOAD_SCANNER')) ? env('UPLOAD_SCANNER') : 'null',

    'scanners' => [
        'null' => NullScanner::class,
        'clamav' => ClamAvScanner::class,
    ],

    /** The disk an upload is stored on until it is scanned and promoted. */
    'disk' => 'temp-uploads',

    /** The largest file the import form accepts, in kilobytes. */
    'max_kb' => 10240,

    /** The most an xlsx may expand to once unzipped, in megabytes; a zip bomb is refused. */
    'max_expanded_mb' => 200,

    /** The most rows (heading included) an import file may hold. */
    'max_rows' => 100000,

    /** How long an unpromoted upload survives before `uploads:prune` removes it. */
    'ttl_hours' => ($ttlHours = (int) env('UPLOAD_TTL_HOURS')) > 0 ? $ttlHours : 24,
];
