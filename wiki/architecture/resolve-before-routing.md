---
title: Why the organization resolves before route model binding
status: current
supersedes: []
code_refs:
    - bootstrap/app.php
    - app/Http/Middleware/ReadOnlyWhileImpersonating.php
    - app/Http/Middleware/ResolveOrganization.php
    - app/Http/Middleware/EnsureOrganizationInGoodStanding.php
    - .ai/rules/bootstrap.md
    - app/Http/Middleware/EnsureApiDocsEnabled.php
updated: 2026-12-26
---

# Why the organization resolves before route model binding

`bootstrap/app.php` prepends `ResolveOrganization` to the middleware priority
list, before `SubstituteBindings`:

```php
->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveOrganization::class)
```

## The reason

Route model binding runs a query. For a scoped model that query goes through the
global scope, which reads the bound organization. Substitute bindings first and
every `{organization}`, `{member}` or `{invitation}` in a route throws
`OrganizationContextMissing` before the controller is ever reached — a 500 on
every scoped route, with a stack trace that points at the framework rather than
at the ordering mistake.

Membership in the `web` group is not enough. The `web` group runs in order, but
the priority list is what decides where the framework's own middleware sits
relative to yours, and `SubstituteBindings` comes from the framework.

## What is safe to change

Appending middleware to the `web` group is routine. `bootstrap/app.php` prepends
`RedirectCustomDomainToApex` to the group, and the appended order is:

`SetContentSecurityPolicy`, `AuthenticateSession`, `EnsureUserIsActive`,
`ReadOnlyWhileImpersonating`, `HandleAppearance`, `SetLocale`, `HonorDoNotTrack`, `ResolveOrganization`,
`EnsureOrganizationInGoodStanding`, `EndImpersonationWithoutGrant`, `EnforceOrganizationNetworkPolicy`, `EnforceOrganizationIdleTimeout`,
`HandleBrand`, `HandleInertiaRequests`, `AddLinkHeadersForPreloadedAssets`.
`ReadOnlyWhileImpersonating` refuses writes during an impersonated session, and
sits right after the active-user check. It also stamps the impersonation log's
heartbeat, which is safe before `ResolveOrganization` because `ImpersonationLog`
is not organization-scoped ([[features/organizations]]).
The middleware added after `ResolveOrganization` need the resolved
organization. `EnsureOrganizationInGoodStanding` reads its subscription to make
a non-paying organization read-only ([[operations/ops-billing]]). The grant check compares the grant with it
([[operations/ops-support-access]]), and the allowlist and idle timeout read
their settings off it ([[domains/organization-network-policy]]).
`SetContentSecurityPolicy` sits first of the appended ones because it only mints the per-request
nonce the response's headers and inline scripts share; it has no organization
to read and nothing later in the stack depends on it running after anything
else ([[operations/ops-csp]]).

Two of those are placed rather than appended. `SetLocale` sits with the other
preference middleware and before anything that produces text, so a validation
message is written in the language the request asked for
([[domains/ux-i18n]]). `HandleBrand` sits _after_ `ResolveOrganization`,
because the palette it injects is the current organization's and there is no
palette to derive before one is bound ([[domains/ux-branding]]).

Reordering or removing the `ResolveOrganization` priority-list entry is not safe, and there is no
version of that change that only breaks a little. `.ai/rules/bootstrap.md` says
the same thing in one line to anyone editing the file.

`bootstrap/app.php` also names the route middleware aliases: `organization`
(`RequireOrganization`), `not-impersonating` (`ForbiddenDuringImpersonation`),
`two-factor` (`EnsureTwoFactorEnabled`), `onboarded`
(`RedirectIfNotOnboarded`, [[domains/ux-onboarding]]), `friction`
(`ProtectPublicForm`, [[operations/ops-csp]]), `billing-webhook`
(`EnsureStripeWebhookConfigured`), `billing-standing`
(`EnsureOrganizationInGoodStanding`) and `api-docs`
(`EnsureApiDocsEnabled`). It also leaves the `appearance`,
`sidebar_state` and `cookie_consent` cookies out of encryption so the server can read them
before hydration (the browser writes the last one).

A second priority-list entry puts `EnsureApiDocsEnabled` before the
authentication middleware, so a disabled API docs page answers a guest with 404
rather than a sign-in redirect (`bootstrap/app.php`,
`app/Http/Middleware/EnsureApiDocsEnabled.php`).

`withRouting()` also passes `health: '/up'`, which registers the framework's
built-in health route; the kit's own `GET /health` is a separate route added in
the `then` callback with no middleware group, so it answers while the database
is down ([[operations/ops-health]]).

Two more things hang off this file. `withBroadcasting()` mounts
`routes/channels.php` behind `['web', 'auth']`, so a channel authorization
request runs the same stack a page does and the permission gates read from a
resolved organization rather than from nothing
([[domains/ux-realtime-notifications]]). And `withExceptions()` now hands every
response to `UserFriendlyExceptionRegistrar`, which is where a recognised
exception is turned into a sentence a person can act on.

See [[domains/organization-resolvers]] for what `ResolveOrganization` delegates
to, and [[architecture/fail-closed-scoping]] for what happens when nothing is
bound.
