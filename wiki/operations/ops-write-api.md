---
title: The write API
status: current
supersedes: []
code_refs:
    - app/Http/Middleware/EnforceIdempotencyKey.php
    - app/Models/ApiIdempotencyKey.php
    - app/Console/Commands/PruneIdempotencyKeysCommand.php
    - config/api.php
    - tests/Feature/Api/IdempotencyKeyTest.php
updated: 2026-12-21
---

# The write API

Writes on `/api/v1` are retry-safe. This page covers the idempotency layer; the
write routes themselves are documented as they land.

## Idempotency keys

`app/Http/Middleware/EnforceIdempotencyKey.php` applies to POST, PATCH and DELETE
only. A client sends an `Idempotency-Key` header (1 to 255 characters).

| Situation | Answer |
| --- | --- |
| POST without the header, `api.idempotency_required` true | 400 |
| First request with a key | Runs; status and body are stored |
| Same key, same method, path and body | The stored response, with `Idempotency-Replayed: true` |
| Same key, different method, path or body | 422 |
| Same key while the first request still runs | 409 |
| The first request ended in a 5xx | Nothing is stored, the key is freed, the client may retry |

Keys are per token: two tokens may use the same key independently. The request
hash is a sha256 of method, path and the body with keys sorted, so key order in
the JSON does not matter. The header value is never logged.

## Why a table

`api_idempotency_keys` (`app/Models/ApiIdempotencyKey.php`) holds the rows, not
the cache. A replay has to survive cache eviction, and the unique index on
`(organization_id, token_id, key)` is the race guard: the middleware claims the
key with an insert that ignores a conflict, so only one of two simultaneous
requests runs. The table is organization-owned and protected by the
`organization_isolation` row-level security policy on PostgreSQL.

## Retention

`config/api.php` sets `idempotency_hours` (default 24, env
`API_IDEMPOTENCY_HOURS`) and `idempotency_lease_minutes` (default 5, env
`API_IDEMPOTENCY_LEASE_MINUTES`): a key still unanswered after the lease belongs to a
request whose worker died, so the middleware clears it and the next retry claims it
instead of getting a 409 until expiry. `api:prune-idempotency-keys`
(`app/Console/Commands/PruneIdempotencyKeysCommand.php`) deletes expired rows
hourly. The model is excluded from organization exports because it is
transport bookkeeping, not the organization's data.
