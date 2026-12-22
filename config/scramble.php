<?php

declare(strict_types=1);

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;

/**
 * Generated API docs (dedoc/scramble). Only the values that differ from the
 * package's own defaults are listed; the merge is one level deep, so each array
 * here replaces the package's whole array of that name.
 */
return [
    'api_path' => 'api/v1',

    // EnsureApiDocsEnabled answers the API_DOCS_ENABLED switch. `can:viewApiDocs`
    // asks the gate in every environment; RestrictedDocsAccess alone skips it
    // in `local`.
    'middleware' => [
        'web',
        'api-docs',
        'auth',
        'two-factor',
        'can:viewApiDocs',
        RestrictedDocsAccess::class,
    ],

    // The document is built on every request. A store would let
    // `scramble:cache` write an entry that never expires (.ai/rules/cache.md)
    // and then serve it after the registry has changed.
    'cache' => [
        'key' => 'scramble.openapi',
        'store' => null,
    ],

    // Off unless asked for by name. The package's default follows APP_DEBUG and
    // adds a script route.
    'dev_tools' => [
        'enabled' => (bool) env('SCRAMBLE_DEV_TOOLS', false),
    ],

    // "Try it" sends no cookies, so a request made from the docs page carries
    // only the token typed into it, never the reader's own session.
    'renderers' => [
        'elements' => [
            'view' => 'scramble::docs',
            'theme' => 'light',
            'hideTryIt' => false,
            'hideSchemas' => false,
            'logo' => '',
            'tryItCredentialsPolicy' => 'omit',
            'layout' => 'responsive',
            'router' => 'hash',
        ],
    ],
];
