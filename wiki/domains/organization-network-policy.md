---
title: Organization IP allowlist and idle timeout
status: current
supersedes: []
code_refs:
    - app/Http/Middleware/EnforceOrganizationNetworkPolicy.php
    - app/Http/Middleware/EnforceOrganizationIdleTimeout.php
    - app/Support/OrganizationNetworkPolicy.php
    - app/Rules/IpRange.php
    - app/Actions/UpdateOrganizationSecurity.php
    - app/Http/Controllers/OrganizationSecurityController.php
    - app/Http/Requests/UpdateOrganizationSecurityRequest.php
    - app/Providers/AppServiceProvider.php
    - bootstrap/app.php
    - routes/api.php
    - routes/ai.php
    - config/security.php
    - config/organizations.php
    - database/migrations/2026_12_22_000400_add_network_policy_to_organizations_table.php
    - tests/Feature/OrganizationNetworkPolicyTest.php
    - tests/Feature/OrganizationIdleTimeoutTest.php
    - tests/Feature/TrustedProxiesTest.php
    - tests/Unit/Rules/IpRangeTest.php
updated: 2026-12-23
---

# Organization IP allowlist and idle timeout

Two per-organization controls, both edited on the organization security page
(`settings/security`, `OrganizationSecurityController`) and stored on the
`organizations` row: `allowed_ip_ranges` (a list of `{cidr, label}`) and
`idle_timeout_minutes`.

## IP allowlist

`EnforceOrganizationNetworkPolicy` is in the `web` group after
`ResolveOrganization` (`bootstrap/app.php`), and on the `/api/v1` group
(`routes/api.php`) and the remote MCP route (`routes/ai.php`). Behaviour:

- A null or empty list means no restriction (`OrganizationNetworkPolicy::restricts`).
- Otherwise a request from outside every CIDR gets a 403, not a 404: the caller
  is a member and already knows the organization exists. Matching is
  `IpUtils::checkIp`, so IPv6 works.
- Super admins are not exempt, so staff impersonating from outside the list are
  refused too.
- `EXEMPT_ROUTES` stay reachable from any address so nobody is locked out of
  their own account: logout, organization switch and create, profile, password,
  two-factor, passkey and email verification routes.

The owner decided in Q4 that the list covers web, API and remote MCP with no
API exemption.

### Self-lockout

`UpdateOrganizationSecurityRequest` rejects a list that does not contain the
saver's current address (422 naming it), unless `confirm_lockout` is set and the
current password is supplied. It also caps the list at 50 entries and validates
each CIDR with the `IpRange` rule. The audit entry records the number of ranges,
never the ranges (`UpdateOrganizationSecurity`).

### Behind a load balancer

The address is `$request->ip()`, so it is the proxy's unless proxies are
trusted. `config/security.php` has `trusted_proxies` (env `TRUSTED_PROXIES`, a
comma-separated list or `*`; empty trusts none). `AppServiceProvider::boot()`
applies it, not `bootstrap/app.php`, because Laravel skips the routing callback
when routes are cached, which is how production runs. Commit `9e7ff36` moved it
for that reason. `tests/Feature/TrustedProxiesTest.php` proves it.

## Idle timeout

`EnforceOrganizationIdleTimeout` keeps a per-organization session key
`organization_last_activity.<id>`. When the gap exceeds the organization's
minutes, it logs out, invalidates the session and redirects to login with a
status message. The minutes are capped by `session.lifetime`, and bounded 5 to
1440 at save time (`organizations.idle_timeout_bounds`). Tokens are untouched, so
the API and MCP are not affected.

Background traffic does not refresh the clock: the broadcasting auth call and
Inertia partial reloads leave the stamp alone, so a tab left open and polling
cannot keep itself alive. Once the session has idled out they are refused like
any other request. This came from `9e7ff36`
(`tests/Feature/OrganizationIdleTimeoutTest.php`).

See [[domains/multi-tenancy]] and [[operations/ops-support-access]].
