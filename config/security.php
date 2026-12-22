<?php

declare(strict_types=1);

return [
    /**
     * Content-Security-Policy. Shipped default is enforcing; report-only is a
     * rollout aid, not a destination. Extra connect-src origins (an analytics
     * host, an AI endpoint the browser talks to) come from the environment.
     */
    'csp' => [
        'enabled' => env('CSP_ENABLED', true) !== false,
        'report_only' => env('CSP_REPORT_ONLY', false) === true,
        'connect' => array_values(array_filter(array_merge(
            [env('POSTHOG_HOST')],
            explode(',', (string) env('CSP_CONNECT_SRC', '')),
        ), static fn (mixed $value): bool => (bool) $value)),

        // Stylesheets the API docs renderer injects without a nonce, allowed
        // by hash on `/docs/api` alone. It changes with the Elements version
        // pinned in resources/views/vendor/scramble/docs.blade.php, and
        // tests/Browser/ApiDocsTest.php fails until it matches.
        'docs_style_hashes' => ["'sha256-MBVp6JYxbC/wICelYC6eULCRpgi9kGezXXSaq/TS2+I='"],
    ],

    /**
     * Public-form friction: a honeypot field that must stay empty and a signed
     * timestamp that must be at least min_seconds old and at most max_age
     * seconds old when the form comes back.
     */
    'friction' => [
        'field' => 'website',
        'min_seconds' => 2,
        'max_age_seconds' => 3600,
    ],

    /**
     * Reject passwords found in known breaches (Have I Been Pwned range API,
     * k-anonymity: only a 5-character hash prefix is sent). The threshold is
     * how many times a password may appear before it is refused. The timeout
     * caps how long a slow HIBP can hold a request.
     */
    'password_uncompromised' => filter_var(env('PASSWORD_UNCOMPROMISED', true), FILTER_VALIDATE_BOOL),
    'password_uncompromised_timeout' => (int) env('PASSWORD_UNCOMPROMISED_TIMEOUT', 3),
    'password_uncompromised_threshold' => (int) env('PASSWORD_UNCOMPROMISED_THRESHOLD', 0),

    /**
     * Proxies whose forwarded headers are trusted, so the address an
     * organization's IP allowlist is checked against is the visitor's and not
     * the load balancer's. A comma-separated list of addresses or "*"; empty
     * trusts none.
     */
    'trusted_proxies' => env('TRUSTED_PROXIES'),
];
