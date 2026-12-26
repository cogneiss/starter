<?php

declare(strict_types=1);

return [
    /**
     * Whether the generated API docs (`/docs/api` and `/docs/api.json`) are
     * served. Off, both answer 404.
     */
    'docs_enabled' => (bool) env('API_DOCS_ENABLED', true),

    /**
     * Days a revoked or expired token, or a usage log row, is kept before the
     * prune commands delete it.
     */
    'retention' => [
        'tokens' => ($tokenDays = (int) env('API_TOKEN_RETENTION_DAYS')) > 0 ? $tokenDays : 30,
        'logs' => ($logDays = (int) env('API_LOG_RETENTION_DAYS')) > 0 ? $logDays : 90,
    ],

    /**
     * Hours a stored Idempotency-Key response is replayed before the key
     * expires and api:prune-idempotency-keys deletes it.
     */
    'idempotency_hours' => ($idempotencyHours = (int) env('API_IDEMPOTENCY_HOURS')) > 0 ? $idempotencyHours : 24,

    /**
     * Minutes an Idempotency-Key may stay unanswered before it is treated as
     * abandoned (the worker died) and can be claimed again.
     */
    'idempotency_lease_minutes' => ($idempotencyLease = (int) env('API_IDEMPOTENCY_LEASE_MINUTES')) > 0 ? $idempotencyLease : 5,

    /**
     * Whether a POST without an Idempotency-Key header is refused with a 400.
     * PATCH and DELETE are only keyed when the client sends the header.
     */
    'idempotency_required' => (bool) env('API_IDEMPOTENCY_REQUIRED', true),

    /**
     * Requests per minute, per plan tier. An organization's tier comes from the
     * `api-rate-tier` Pennant feature; `default` names the tier used when no
     * override is active. Both limits apply — the stricter one wins.
     */
    'rate_tiers' => [
        'default' => 'standard',
        'tiers' => [
            'standard' => [
                'per_token' => 60,
                'per_organization' => 120,
            ],
            'pro' => [
                'per_token' => 600,
                'per_organization' => 1200,
            ],
        ],
    ],

    /**
     * Failed bearer-token attempts (401s) one address may make per minute
     * before every request from it is a 429 until the window clears.
     */
    'failed_auth_per_minute' => ($failedAuth = (int) env('API_FAILED_AUTH_PER_MINUTE')) > 0 ? $failedAuth : 30,

    /**
     * Seconds between two last-used writes for one token.
     */
    'last_used_interval_seconds' => 60,

    /**
     * When a token is worth a look, judged from its last 24 hours of request
     * log. Fewer than `min_requests` is always ok; one rule met is watch, two or
     * more is suspicious. `throttled` and `refused` are shares of the requests
     * answered 429 and 403 or 404; `sustained` is the share of what the tier's
     * `per_token` limit allows in 24 hours. `digest` switches the daily mail.
     */
    'risk' => [
        'min_requests' => 100,
        'throttled' => 0.10,
        'refused' => 0.25,
        'sustained' => 0.50,
        'digest' => (bool) env('API_RISK_DIGEST', true),
    ],
];
