---
title: API usage logging and rate tiers
status: current
supersedes: []
code_refs:
    - app/Http/Middleware/LogApiRequest.php
    - app/Http/Middleware/ApplyRateTier.php
    - app/Models/ApiRequestLog.php
    - app/Actions/SummarizeApiUsage.php
    - app/Http/Controllers/OrganizationApiUsageController.php
    - app/Console/Commands/PruneApiRequestLogsCommand.php
    - config/api.php
    - tests/Feature/ApiUsageTest.php
    - tests/Feature/RateTierTest.php
    - app/Data/ApiUsageData.php
    - app/Data/ApiUsageRowData.php
updated: 2026-12-26
---

# API usage logging and rate tiers

Every request to the read API ([[operations/ops-read-api]]) writes one row:
which token, which organization, which route, the status and the duration.
Never the token value and never the response body.

## Rate tiers

Limits live in `config/api.php` under `rate_tiers`, per plan tier. An
organization's tier comes from the `api-rate-tier` Pennant feature; with no
override the `default` tier applies. Each tier carries two limits — per token
and per organization — and both are enforced, so a tenant cannot dodge its
organization ceiling by minting more tokens. `ApplyRateTier` answers 429 with
the standard rate-limit headers when either is exceeded.

## The usage dashboard

The usage page in organization settings reads the same log rows through
`SummarizeApiUsage` — requests over time, top routes, and how close the
organization is to its tier. There is no second bookkeeping to drift from the
truth. `ApiUsageData` is the shape it returns: the start of the window,
total and throttled request counts, the tier name, its limit and what remains,
and three breakdowns (`daily`, `endpoints`, `tokens`) of `ApiUsageRowData`
rows, each a name and a request count.

## Risk rating

`AssessApiTokenRisk` rates each token from its last 24 hours of the request
log: `ok`, `watch` or `suspicious`. Three rules, thresholds in `api.risk`
(`config/api.php`): 10% of requests answered 429, 25% answered 403 or 404, and
total requests of at least half of what the tier's `per_token` limit allows in
a day. Fewer than 100 requests is always ok; one rule met is watch, two or more
is suspicious. Nothing is stored and nothing is blocked. The usage page lists
the organization's tokens that are not ok under "Worth a look", and
`php artisan api:report-risk` (daily at 07:00, switch `API_RISK_DIGEST`) mails
the same list across organizations, at most 50 rows, to active platform admins.

## Retention

`php artisan api:prune-logs` deletes rows older than the retention window in
`config/api.php`. The window is config, not code, because how long usage data
is kept is a policy decision, and it interacts with GDPR deletion —
[[operations/ops-gdpr]].

`SummarizeApiUsage` and `api:prune-logs` run their cross-organization queries inside
`RowSecurity::bypass` ([[operations/ops-row-level-security]]).
