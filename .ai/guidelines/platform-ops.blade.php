- The platform ops layer is `routes/api.php`, `app/Http/Controllers/Api`, `app/Webhooks`, `app/Admin`, `app/Support/Analytics`, `app/Support/Reporting`, `app/Support/Health` and their middleware. Read `.ai/rules/platform-ops.md` and load the `platform-ops` skill before editing.
- Never log a token, a webhook secret, a signature or a provider key. Scope at the query level: a foreign id is a 404.

@scoped(['routes/api.php', 'app/Http/Controllers/Api/**', 'app/Http/Middleware/**', 'app/Actions/AssessApiTokenRisk.php', 'app/Listeners/RecordApiTokenUse.php', 'app/Webhooks/**', 'app/Admin/**', 'app/Support/Analytics/**', 'app/Support/Reporting/**', 'app/Support/Health/**', 'config/api.php', 'config/webhooks.php', 'config/audit.php'])
- Every API request resolves its organization from the token, never from a header, a route parameter or a request body. `EnsureTokenMatchesOrganization` enforces it; `tests/Feature/ApiTokenScopeTest.php` attacks it.
- The API is registry-driven. A resource joins by registration and is read-only unless it implements `WritableResource`, which alone adds `POST`, `PATCH`, `DELETE` and the `write:<key>` ability (never implied by `read:`). Writes go through Actions with validated keys only.
- Rate limits come from `config/api.php` and the organization's tier from the `api-rate-tier` Pennant feature. Usage rows come from `LogApiRequest` and are pruned by `api:prune-logs`.
- Webhook deliveries are signed with Standard Webhooks headers (an HMAC of `{id}.{timestamp}.{body}`). `SsrfGuard` checks the destination at save time and again after DNS resolution at delivery time — the second check defeats rebinding; never remove it.
- A token may be pinned to IP ranges (`EnforceTokenNetworkPolicy`, narrows only), failed auth is throttled per address, and `AssessApiTokenRisk` rates tokens from the request log when read. Thresholds live in `config/api.php`.
@endscoped
