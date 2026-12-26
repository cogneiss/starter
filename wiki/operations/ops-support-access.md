---
title: Support access grants and impersonation
status: current
supersedes: []
code_refs:
    - app/Models/SupportAccessGrant.php
    - app/Policies/SupportAccessGrantPolicy.php
    - app/Actions/GrantSupportAccess.php
    - app/Actions/RevokeSupportAccess.php
    - app/Actions/StartImpersonation.php
    - app/Actions/StopImpersonation.php
    - app/Http/Middleware/EndImpersonationWithoutGrant.php
    - app/Http/Middleware/ReadOnlyWhileImpersonating.php
    - app/Http/Controllers/SupportAccessGrantController.php
    - app/Support/Impersonation.php
    - app/Console/Commands/EndStaleImpersonationsCommand.php
    - app/Models/ImpersonationLog.php
    - config/impersonation.php
    - bootstrap/app.php
    - routes/web.php
    - routes/console.php
    - database/migrations/2026_12_22_000300_create_support_access_grants_table.php
    - database/migrations/2026_12_22_000310_add_support_access_grant_id_to_impersonation_logs_table.php
    - tests/Feature/SupportAccessGrantTest.php
    - tests/Feature/ImpersonationRequiresGrantTest.php
    - tests/Feature/AttackReviewRegressionsTest.php
    - todo/specs/adonis-adoption.md
updated: 2026-12-26
---

# Support access grants and impersonation

Platform staff can sign in as a user to help them. Since the Adonis adoption
work, that is only possible while the customer's organization has an active,
customer-approved grant. The grant is the customer's consent; the audit trail
is the record.

## The grant

A member holding the `support.manage` permission (the policy is
`SupportAccessGrantPolicy`) opens the organization's support-access settings
page and grants access for 1 to 72 hours with an optional note.
`config/impersonation.php` holds the ceiling (`grant_max_hours`, 72) and the
switch (`require_customer_grant`).

- One active grant per organization. `GrantSupportAccess` locks the active row
  and moves its expiry when one exists, so granting twice extends instead of
  stacking.
- Revoking (`RevokeSupportAccess`) sets `revoked_at` and `revoked_by_id`. The row
  stays, so members can see which staff used a grant; revoking twice keeps the
  first stamp.
- A grant id is read through the organization scope: another organization's id
  is a 404, a member without the permission gets 403.

Any platform staff member may use an active grant. The owner chose this over a
named grantee (Q2 in `todo/specs/adonis-adoption.md`), which would have added a
`grantee_user_id` column.

## Starting an impersonation

`StartImpersonation` refuses with an `AuthorizationException` unless the actor is
a super admin, the target is not, the target is active, no impersonation is
already running, and, when `require_customer_grant` is on, the target's
`current_organization_id` has an active grant (`SupportAccessGrant::activeFor`).
The log row stores `support_access_grant_id`. The config value fails closed:
only a plain false switches the requirement off; an empty or misspelled value
keeps it on (`config/impersonation.php`).

## The grant is checked against the organization the request resolved

`EndImpersonationWithoutGrant` runs in the `web` group after
`ResolveOrganization` (`bootstrap/app.php`). On each impersonated request it
ends the session when the log's grant is expired or revoked, or when the grant's
`organization_id` differs from `OrganizationContext::id()`.

The first version compared against the user's `current_organization_id`. An
attack review found that a subdomain or header resolving a different
organization slipped past it, so the commit `3eb0a59` moved the middleware after
`ResolveOrganization` and compares with the acting organization.
`tests/Feature/AttackReviewRegressionsTest.php` holds the regression.

## What an impersonated session cannot do

`ReadOnlyWhileImpersonating` refuses every write with a 403 in one place, so a
route added later is covered the day it exists. The only writes allowed are
`user-impersonation.destroy`, `logout`, the `broadcasting/auth` handshake and a
precognitive request on a route that stops it before the controller. These reads
are also denied, because they would hand over credentials or data:

- by path: `user/two-factor-*`, `user/passkeys*`, `user/confirm-password*`
- by route name: `two-factor.*`, `passkey.*`, `browser-session.show`,
  `import.download`, `gdpr-export.download`, `organization-export.download`
- any CSV or xlsx export (`ResourceQuery::exportFormat`)

`organization-export.download` was added in `3eb0a59`; before it, staff could
fetch an export zip through a signed link.

`impersonation:end-stale` (hourly, `routes/console.php`) closes log rows whose
session expired before the admin stopped: it stamps `ended_at` on any open log
not updated within `session.lifetime` minutes. The heartbeat that keeps a live
log fresh is written on each impersonated request (`Impersonation::heartbeat`).

## Not documented

How an organization is notified when staff start a session is not documented
here; the pages above read the log only.
