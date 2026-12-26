---
title: API token hardening and risk flags
status: current
supersedes: []
code_refs:
    - app/Http/Middleware/ThrottleFailedApiAuthentication.php
    - app/Http/Middleware/EnforceTokenNetworkPolicy.php
    - app/Listeners/RecordApiTokenUse.php
    - app/Actions/AssessApiTokenRisk.php
    - app/Console/Commands/ReportApiRiskCommand.php
    - app/Notifications/ApiRiskDigest.php
    - app/Data/ApiTokenRiskData.php
    - app/Enums/ActivityRisk.php
    - config/api.php
    - routes/api.php
    - routes/console.php
updated: 2026-12-26
---

# API token hardening and risk flags

Four additions around the bearer-token API (`routes/api.php`). None of them
changes who a token may act as. See [[operations/ops-api-tokens]] for the tokens
themselves.

## Failed attempts are throttled by address

`ThrottleFailedApiAuthentication` is the first middleware on the group. Each 401
counts against the caller's address, and over `api.failed_auth_per_minute` (30,
or `API_FAILED_AUTH_PER_MINUTE` when positive) every request from that address
is a 429 with `Retry-After`, before the token is looked up. An IPv6 address is
reduced to its /64. Known limit, in the class comment: a valid token behind the
same address waits too.

## A token can be pinned to addresses

`EnforceTokenNetworkPolicy` runs after the organization's own policy
(`EnforceOrganizationNetworkPolicy`). When the token has `allowed_ip_ranges`, a
request from outside them is a 403. The list only narrows: the organization
policy still applies first ([[domains/organization-network-policy]]). The date
picker on the token form sets the expiry
(`resources/js/pages/organization/api-tokens.tsx`).

## Last-used writes are quiet

`RecordApiTokenUse` replaces Sanctum's own write. It saves `last_used_at` at most
once per `api.last_used_interval_seconds` (60) and does it quietly, so the audit
log does not get a row per request.

## Risk flags and the daily digest

`AssessApiTokenRisk` rates each live token from its last 24 hours of
`api_request_logs`. Nothing is stored. With fewer than `api.risk.min_requests`
(100) requests a token is fine. Three rules count: 429 answers at least 10% of
requests, 403 or 404 answers at least 25%, or volume of at least 50% of what the
organization's tier allows per token over 24 hours. One rule is `watch`, two or
more is `suspicious` (`app/Enums/ActivityRisk.php`). The rating blocks nothing.

`api:report-risk` runs daily at 07:00 (`routes/console.php`). It mails every
active platform admin the list, suspicious first, capped at 50 rows, through
`ApiRiskDigest`. It sends nothing when no token is flagged or when
`api.risk.digest` (`API_RISK_DIGEST`, default on) is off. The mail names
organizations, token names and reasons, and escapes customer text; it never holds
a token value.

## Related

- [[operations/ops-api-tokens]]
- [[operations/ops-read-api]]
- [[operations/ops-write-api]]
