---
paths:
    - "routes/api.php"
    - "app/Http/Controllers/Api/**"
    - "app/Http/Middleware/EnsureTokenMatchesOrganization.php"
    - "app/Http/Middleware/EnforceTokenNetworkPolicy.php"
    - "app/Http/Middleware/ThrottleFailedApiAuthentication.php"
    - "app/Actions/AssessApiTokenRisk.php"
    - "app/Listeners/RecordApiTokenUse.php"
    - "app/Http/Middleware/ApplyRateTier.php"
    - "app/Http/Middleware/LogApiRequest.php"
    - "app/Http/Middleware/EnsurePlatformAdmin.php"
    - "app/Http/Middleware/SetContentSecurityPolicy.php"
    - "app/Http/Middleware/ProtectPublicForm.php"
    - "app/Webhooks/**"
    - "app/Admin/**"
    - "app/Support/Analytics/**"
    - "app/Support/Reporting/**"
    - "app/Support/Health/**"
    - "config/api.php"
    - "config/webhooks.php"
    - "config/audit.php"
---

# The platform ops layer

## The token is the organization

Every `/api/v1` request resolves its organization from the presented token —
never from a header, a route parameter or a request body.
`EnsureTokenMatchesOrganization` enforces it and
`tests/Feature/ApiTokenScopeTest.php` attacks it. Tokens are shown once at
creation and stored hashed; there is no code path that can print one back.
A token whose owner is disabled is refused (`Sanctum::authenticateAccessTokensUsing`
in `AppServiceProvider`); it is not revoked.

## A token can be narrowed and is watched

A token may carry `allowed_ip_ranges`. `EnforceTokenNetworkPolicy` answers 403
from any other address, and only narrows: the organization's own network policy
still applies first. `ThrottleFailedApiAuthentication` counts each 401 against
the caller's address (`api.failed_auth_per_minute`) and answers 429 before the
token is looked up. `RecordApiTokenUse` writes `last_used_at` at most once per
`api.last_used_interval_seconds`. `AssessApiTokenRisk` rates tokens from the last
24 hours of the request log when read and stores nothing; thresholds are
`api.risk`, and `api:report-risk` mails the daily digest. Never log a token or
the matching address list into a message.

## A foreign id is a 404

API reads scope at the query level, exactly like the web list kit. A record
from another organization does not 403 — it does not exist. Same rule in the
admin area: without the `platform` ability, `/admin` itself is a 404.

## The API is registry-driven; writes only for `WritableResource`

`routes/api.php` exposes the resource catalogue; a new resource joins the API
by registration, not by a new controller. A resource is read-only unless it
also implements `App\Resources\WritableResource`; only then do `POST`,
`PATCH` and `DELETE` and the `write:<key>` ability exist for it. A `write:`
ability never implies `read:`. The write controller validates against the
resource's own rules, passes only validated keys on, checks the policy on the
token's user, and goes through Actions, never a model write of its own.

A registered resource is documented with no extra step; never hand-write a path.

## Every write route carries `EnforceIdempotencyKey`

A POST, PATCH or DELETE route on `/api/v1` runs `EnforceIdempotencyKey`, so a
retried write replays the stored response instead of running twice. Never log
the `Idempotency-Key` header value.

## Rate tiers and usage live in config and Pennant

Limits come from `config/api.php`; an organization's tier comes from the
`api-rate-tier` Pennant feature, never from a column you invent. Every request
is logged by `LogApiRequest` and pruned by `api:prune-logs`.

## Never log a secret

No token, webhook secret, signature or provider key reaches a log, an audit
row, an error report or an analytics event.
`tests/Feature/WebhookSecretLogCanaryTest.php` sweeps for a canary; keep it
passing, never widen its exclusions.

## Webhooks are signed and SSRF-guarded twice

Deliveries carry Standard Webhooks headers, signed as an HMAC of `{id}.{timestamp}.{body}`. `SsrfGuard` refuses
non-routable destinations at save time and again at delivery time after DNS
resolution — the second check defeats rebinding, so never "optimize" it away.
Retry ladder and deactivation thresholds come from `config/webhooks.php`.

## Analytics waits for consent

A request with a session sends no analytics event until the `cookie_consent`
cookie says `granted`. Send through `DispatchesAnalytics`, which holds that
gate, and read the cookie only through `CookieConsent`.

## Seams stay silent without keys

Sentry and PostHog bind their null implementations when their keys are blank.
The app, the pages and the whole suite boot with an empty `.env`; a change
that makes any of them require a key fails `ZeroKeyBootTest`.

The long versions live in `wiki/operations/ops-*.md`.
