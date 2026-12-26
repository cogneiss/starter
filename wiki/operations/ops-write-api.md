---
title: The write API
status: current
supersedes: []
code_refs:
    - app/Http/Middleware/EnforceIdempotencyKey.php
    - app/Models/ApiIdempotencyKey.php
    - app/Console/Commands/PruneIdempotencyKeysCommand.php
    - config/api.php
    - routes/api.php
    - app/Http/Controllers/Api/ResourceWriteController.php
    - app/Resources/WritableResource.php
    - app/Resources/Definitions/OrganizationInvitationResource.php
    - app/Actions/UpdateOrganizationInvitationRole.php
    - app/Support/OrganizationRoleRules.php
    - app/Exceptions/SeatLimitReached.php
    - app/Listeners/RecordModelActivity.php
    - tests/Feature/Api/InvitationWriteApiTest.php
    - tests/Feature/Api/IdempotencyKeyTest.php
    - app/Support/ApiDocs/ResourceDocument.php
    - app/Support/ApiDocs/ResourceOperations.php
    - app/Support/ApiDocs/OperationResponses.php
    - app/Support/ApiDocs/OperationParameters.php
updated: 2026-12-26
---

# The write API

`/api/v1` can change a resource when that resource opts in. This page covers the
routes, the abilities, the error codes and the idempotency layer.

## Routes and abilities

`routes/api.php` registers `POST {resource}`, `PATCH {resource}/{id}` and
`DELETE {resource}/{id}` (names `api.resources.store`, `.update`, `.destroy`)
behind the read pipeline plus `EnforceIdempotencyKey`. The pipeline now starts with
`ThrottleFailedApiAuthentication` and includes `EnforceTokenNetworkPolicy`
([[operations/ops-api-token-hardening]]). They are served by
`app/Http/Controllers/Api/ResourceWriteController.php` for every resource that
implements `app/Resources/WritableResource.php`; organization invitations are the
first. `PUT` and a `POST` to a record are not routed and answer 405.

A token needs `write:<key>` to write. It never implies `read:<key>` and the
reverse holds too. `app/Support/ApiAbilities.php` offers `write:<key>` only for
writable resources, so the token form lists nothing a token could not use.

The controller answers in this order:

| Step | Answer |
| --- | --- |
| Key not in the registry | 404 |
| Resource not a `WritableResource` | 405, whatever the token holds |
| Token lacks `write:<key>` | 403 |
| Record outside the token's organization (update, destroy) | 404 |
| Policy of the token's user refuses (`create`, `update`, `delete`) | 403 |
| Input fails the resource's `storeRules()` or `updateRules()` | 422 in the standard error bag |
| The organization has no free seat | 422 with `code: seat_limit_reached` |
| Created, updated, destroyed | 201 with the Data class, 200 with the Data class, 204 |

Only the keys a rule names reach the resource, so a body cannot set `token`,
`accepted_at` or any other column. A body that names another organization is a
404 before the controller runs ([[operations/ops-read-api]]).

## Generated docs

The OpenAPI document ([[operations/ops-read-api]]) lists `post`, `patch` and
`delete` for every writable resource, with the `write:<key>` ability as
`x-required-ability`, the body from the resource's rules and the
`Idempotency-Key` header, required on `post` only
(`app/Support/ApiDocs/ResourceDocument.php`, which builds them through
`app/Support/ApiDocs/ResourceOperations.php`,
`app/Support/ApiDocs/OperationParameters.php` and
`app/Support/ApiDocs/OperationResponses.php`).

## Invitations

`OrganizationInvitationResource` sends `store` to `CreateOrganizationInvitation`,
`update` to `UpdateOrganizationInvitationRole` (pending invitations only) and
`destroy` to `RevokeOrganizationInvitation`. Before either write,
`OrganizationRoleRules::assertAssignable` refuses a role that does not exist or
that holds a permission the token's user lacks, so a narrow token user cannot
invite someone into a wider role. The response never contains the invitation
token.

## Audit

Model changes made through a write route are recorded by
`app/Listeners/RecordModelActivity.php` with `via: api` and the id of the token
that made them. The token itself is never written.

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

`config/api.php` also holds the token hardening settings: `failed_auth_per_minute`,
`last_used_interval_seconds` and the `risk` thresholds. They are explained in
[[operations/ops-api-token-hardening]].
