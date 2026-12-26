---
title: Two-factor by role, with a grace period
status: current
supersedes: []
code_refs:
    - app/Support/TwoFactorPolicy.php
    - app/Actions/UpdateTwoFactorPolicy.php
    - app/Http/Middleware/EnsureTwoFactorEnabled.php
    - app/Http/Controllers/OrganizationTwoFactorPolicyController.php
    - app/Http/Requests/UpdateTwoFactorPolicyRequest.php
    - app/Data/TwoFactorRoleData.php
    - app/Data/OrganizationSecurityData.php
    - app/Models/Role.php
    - app/Models/OrganizationMembership.php
    - app/Models/Organization.php
updated: 2026-12-26
---

# Two-factor by role, with a grace period

An owner or admin can require two-factor for the whole organization or only for
chosen roles, and can give members days to set it up before they are held.

## Who is asked

`App\Support\TwoFactorPolicy::applies()` is true when the organization's
`require_two_factor` switch is on, or when the member holds a role of that
organization whose `requires_two_factor` column is true (`app/Models/Role.php`).
The role lookup reads `model_has_roles` joined to `roles`, both filtered to the
organization, so a role in another organization never counts.

## The grace clock

`organizations.two_factor_grace_days` (0 to 90) is how long a member keeps
working. The clock lives on `organization_memberships.two_factor_grace_ends_at`.
`startGrace()` writes it once, at the member's first request while the
requirement applies, with one conditional update that only fills a null. Grace 0
holds at once.

`deadline()` returns null when there is no grace, when the requirement does not
apply, or when the clock has not started. The first deadline is also written to
the audit log as `two_factor_grace_started`, so leaving and rejoining reads the
earlier deadline back and cannot buy a fresh clock.

Known limits, stated in `app/Support/TwoFactorPolicy.php`: switching a
requirement off and on again does not restart a clock that already ran out, and
`audit:prune` erases the logged deadline after the audit retention, so a rejoin
after that gets a new clock.

## What the middleware does

`App\Http\Middleware\EnsureTwoFactorEnabled` sends a member to `two-factor.show`
when the requirement applies, they have not enabled two-factor, they are not
being impersonated, and the deadline is missing or past. These routes stay
reachable so the member can fix it or leave: `two-factor.*`, `password.confirm*`,
`verification.*`, `logout`, `organization-switch.update`,
`organization-leave.store`, `user.destroy` and `gdpr-export.*`.

## Saving the policy

`organization-two-factor-policy.update` (`OrganizationTwoFactorPolicyController`)
authorizes `update` on the organization, validates through
`UpdateTwoFactorPolicyRequest` (role ids must exist in this organization, grace
days between 0 and 90) and calls `UpdateTwoFactorPolicy` in one transaction. The
action sets exactly the given roles to required and every other role of the
organization to not required, saves the grace days, shortens any running clock
that now exceeds the new grace, and writes one `security_updated` audit entry
holding both values. The screen is `organization-security.edit`, fed by
`OrganizationSecurityData` and `TwoFactorRoleData`.

## Related

- [[features/organizations]] — the security screen
- [[domains/organization-network-policy]] — the other setting on the same page
- [[operations/ops-audit-log]] — where the two entries land
