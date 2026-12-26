---
title: Per-organization API tokens
status: current
supersedes: []
code_refs:
    - app/Actions/CreateApiToken.php
    - app/Actions/RevokeApiToken.php
    - app/Models/ApiToken.php
    - app/Http/Controllers/OrganizationApiTokenController.php
    - app/Http/Requests/StoreApiTokenRequest.php
    - app/Policies/ApiTokenPolicy.php
    - app/Console/Commands/PruneApiTokensCommand.php
    - tests/Feature/ApiTokenTest.php
    - app/Data/ApiTokenData.php
    - app/Support/ApiAbilities.php
    - app/Providers/AppServiceProvider.php
    - app/Actions/DisableUser.php
    - routes/ai.php
    - app/Mcp/Servers/StarterAiServer.php
updated: 2026-12-26
---

# Per-organization API tokens

A token belongs to an organization, not to a user. Whoever holds it acts as
that organization on the read API — see [[operations/ops-read-api]] — and the
organization is resolved from the token itself, never from a header, a route
parameter or a request body.

Hardening added later (address pinning, failed-auth throttle, quiet last-used writes,
risk flags and a daily digest) is in [[operations/ops-api-token-hardening]].

## Creation and the one showing

`App\Actions\CreateApiToken` creates the token through Sanctum with the
organization pinned on the row. The plaintext value is returned exactly once,
by the create response; the database keeps only the hash. There is no
"reveal" endpoint to add later — losing the value means creating a
replacement, which is also the rotation story: create the new token, deploy
it, revoke the old one through `App\Actions\RevokeApiToken`.

## Abilities and expiry

A token carries a list of scoped abilities (`read:users` and friends) and an
optional expiry. `StoreApiTokenRequest` validates both, and abilities must be in `ApiAbilities::all()`, which derives one `read:<key>` per registered resource at call time (`app/Support/ApiAbilities.php`), so a new resource needs no change here; `ApiTokenPolicy`
decides who in the organization may manage tokens at all.

## What the list shows

`ApiTokenData` is the settings row: id, name, abilities, last-used and expiry
times, creation time. The plaintext is not a field and, per its docblock,
exists only in the flash message of the creating request.

## A disabled account

A platform admin disabling a user does not revoke their tokens. A Sanctum
callback in `AppServiceProvider` refuses a token whose owner is inactive with a
401 on `/api/v1` and `/mcp`, and `revoked_at` stays null, so enabling the
account restores the integration ([[operations/ops-admin-area]]).

Known limit: the local stdio MCP entry uses no token. It signs in the member
named by `STARTER_MCP_USER` without checking `is_active`, so disabling an account
does not close it (`routes/ai.php`, `app/Mcp/Servers/StarterAiServer.php`).

## Retention

`php artisan tokens:prune` deletes revoked and expired tokens once they age
past the retention window in `config/api.php`. Until then they stay visible
in settings, so an operator can see what was revoked and when.

Usage produced by these tokens is logged and rate-limited — see
[[operations/ops-usage-and-limits]] — and every token row also appears in the
admin area, hashed, never plaintext ([[operations/ops-admin-area]]).

`ApiAbilities::all()` now also lists `mcp:use` (`ApiAbilities::MCP_USE`), which
opens the remote MCP endpoint and nothing more; what a client can read there is
still bound by its `read:<key>` abilities ([[domains/ai-mcp-server]]).
`ApiToken`'s lookup by id runs under `RowSecurity::bypass`, since no organization is
bound yet, and `tokens:prune` does too ([[operations/ops-row-level-security]]).
