---
paths:
  - 'app/Admin/**'
  - 'app/Http/Controllers/Api/**'
  - 'app/Http/Middleware/**'
  - 'app/Support/Analytics/**'
  - 'app/Support/Health/**'
  - 'app/Support/Reporting/**'
  - 'app/Webhooks/**'
  - config/api.php
  - config/audit.php
  - config/webhooks.php
  - routes/api.php
---

# Admin Analytics Api Health Middleware Reporting Webhooks Config Routes

- Every API request resolves its organization from the token, never from a header, a route parameter or a request body. `EnsureTokenMatchesOrganization` enforces it; `tests/Feature/ApiTokenScopeTest.php` attacks it.
- The API is registry-driven. A resource joins by registration and is read-only unless it implements `WritableResource`, which alone adds `POST`, `PATCH`, `DELETE` and the `write:<key>` ability (never implied by `read:`). Writes go through Actions with validated keys only.
- Rate limits come from `config/api.php` and the organization's tier from the `api-rate-tier` Pennant feature. Usage rows come from `LogApiRequest` and are pruned by `api:prune-logs`.
- Webhook deliveries are signed with Standard Webhooks headers (an HMAC of `{id}.{timestamp}.{body}`). `SsrfGuard` checks the destination at save time and again after DNS resolution at delivery time — the second check defeats rebinding; never remove it.
