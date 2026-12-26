---
title: Organization resolvers
status: current
supersedes: []
code_refs:
    - app/Auth/Contracts/OrganizationResolver.php
    - app/Auth/Resolvers/DomainOrganizationResolver.php
    - app/Auth/Resolvers/SessionOrganizationResolver.php
    - app/Auth/Resolvers/SingleOrganizationResolver.php
    - app/Auth/Resolvers/SubdomainOrganizationResolver.php
    - app/Actions/FindHomeOrganization.php
    - app/Enums/HostKind.php
    - app/Http/Controllers/DomainCheckController.php
    - app/Http/Controllers/OrganizationSwitchController.php
    - app/Http/Middleware/RequireOrganization.php
    - app/Http/Middleware/EndImpersonationWithoutGrant.php
    - app/Http/Middleware/RedirectCustomDomainToApex.php
    - app/Http/Middleware/ResolveOrganization.php
    - app/Providers/AppServiceProvider.php
    - app/Support/HostClassifier.php
    - app/Support/MissingOrganizationResponse.php
    - app/Support/OrganizationUrl.php
    - bootstrap/app.php
    - config/organizations.php
updated: 2026-12-26
---

# Organization resolvers

`app/Http/Middleware/ResolveOrganization.php` asks one resolver which
organization this request belongs to, then binds it into
`OrganizationContext`. Which resolver is bound comes from
`organizations.resolver` in `config/organizations.php`
(`ORGANIZATIONS_RESOLVER`), wired up in `app/Providers/AppServiceProvider.php`.

Three implement `app/Auth/Contracts/OrganizationResolver.php`:

| Key         | File                                | Picks                                                      |
| ----------- | ----------------------------------- | ---------------------------------------------------------- |
| `session`   | `SessionOrganizationResolver.php`   | the user's `currentOrganization` (default)                 |
| `single`    | `SingleOrganizationResolver.php`    | the user's oldest organization                             |
| `subdomain` | `SubdomainOrganizationResolver.php` | the organization whose `slug` matches the first host label |

All three verify membership with `belongsToOrganization` before binding. That
check is not a formality: a session value, a URL host and a stale row are all
attacker-influenced or stale-able inputs, and a resolver that trusts one of them
hands over another organization's data with the scope working exactly as designed.

`single` exists for applications that will only ever have one organization. It
keeps the scoping machinery in place, so growing into real multi-tenancy later is
a config change rather than a migration of every query.

`subdomain` is off by default: it needs wildcard DNS and a wildcard certificate.

Ordering matters: the middleware runs before route model binding, for the reason
in [[architecture/resolve-before-routing]]. Sign-in is a separate mechanism, in
[[features/authentication]]; the former `AuthDriver` seam that shared this
directory is gone ([[domains/auth-drivers]], superseded).

## Subdomain navigation

In `subdomain` mode the host names the organization, so a member can end up on a
host that binds nothing: the main host, another organization's subdomain or an
unknown one. `app/Http/Middleware/RequireOrganization.php` hands that request to
`app/Support/MissingOrganizationResponse.php`, which redirects a page visit to the
home organization picked by `app/Actions/FindHomeOrganization.php`. JSON and
precognition requests, and users with no home organization, get the screen that
creates one. A read on an apex host keeps its path and query; everything else
goes to `/dashboard`.

`app/Support/OrganizationUrl.php` builds the address from `app.url` and the
stored slug only, so a forged `Host` header cannot steer the redirect.
`app/Http/Controllers/OrganizationSwitchController.php` uses the same builder to
move the browser after a switch.

A route that binds an organization-scoped model fails before the middleware runs.
`bootstrap/app.php` answers that `OrganizationContextMissing` the same way, only
for a signed-in user on a route with the `organization` middleware that has not
passed it. `app/Support/MissingOrganizationResponse.php` does not check that a
binding raised the exception, so a scoped query in a middleware that runs before
`RequireOrganization` gets the same answer. Past that middleware, or on a route
without it, the exception is still a reported 500. Moving the middleware ahead
of the bindings was rejected: it also jumps ahead of the deactivation,
impersonation and email verification checks.

The session cookie has to cover the subdomains. Set `SESSION_DOMAIN` to the
parent domain: without it a user has to sign in again on every subdomain.

Known limits:

- With nothing bound, `app/Http/Middleware/EndImpersonationWithoutGrant.php`
  runs first and ends a grant-backed impersonation before the redirect. A route
  that binds a model is the exception: `bootstrap/app.php` substitutes bindings
  before the deactivation, verification and impersonation checks, so its
  redirect answers first and those checks run on the home host.
- With `organizations.strict` off, a deep link that binds a model with nothing
  bound stays a 404.

## What else the provider binds

`AppServiceProvider` is where other decisions are made once rather than at every call
site:

- `FileScanner` resolves from `config('uploads.scanner')` against the named map
  in `config('uploads.scanners')`, falling back to `NullScanner` when the name is
  unknown. A typo'd scanner name therefore degrades to the loud no-op scanner
  rather than to no binding at all ([[domains/ux-import-and-uploads]]).
- The `database` notification driver is replaced with
  `OrganizationDatabaseChannel` inside `Notification::resolved()`, so every
  stored notification carries the organization it was raised in. Laravel resolves
  that driver through the container, which is why the swap belongs here and not
  in each notification ([[domains/ux-realtime-notifications]]).
- `boot()` registers the health checks on the `spatie/laravel-health` registry:
  database, cache, queue, schedule, disk and debug mode. `HealthReport` reads that
  registry rather than being bound here ([[operations/ops-health]]).

## Host classifier

`app/Support/HostClassifier.php` is the one place that decides what a request
host is, returning an `app/Enums/HostKind.php`. The host is lower-cased and
stripped of its port and trailing dot, then:

- `Apex`: the host of `app.url`, or a host listed in `organizations.apex_hosts`
  (`config/organizations.php`), so a `www.` or marketing host can be apex too.
- `OrganizationSubdomain`: exactly one label left of an apex host, and that label
  is not reserved.
- `Unknown`: an IP literal, an empty host, a reserved label, or more than one
  label left of an apex host (`a.b.example.test` is never a slug).
- `CustomDomain`: any other name.

`SubdomainOrganizationResolver` binds only for `OrganizationSubdomain`; host
checks elsewhere call the classifier rather than string-matching `app.url`
(`.ai/rules/bootstrap.md`). It is bound as a singleton in
`app/Providers/AppServiceProvider.php`.

## Reserved labels

The classifier returns `Unknown` when the host's label is a reserved slug, so
`SubdomainOrganizationResolver` returns no organization, so a database row that predates the reserved list
cannot capture `admin.` or `www.` ([[domains/reserved-slugs]]).

## Domain resolver

`DomainOrganizationResolver` (`organizations.resolver = domain`) is a superset of
the other host-based resolvers. It asks `HostClassifier` what the host is:

- `Apex` defers to `SessionOrganizationResolver`.
- `OrganizationSubdomain` defers to `SubdomainOrganizationResolver`.
- `CustomDomain` looks up a verified `purpose = host` row in
  `organization_domains` ([[domains/organization-domains]]), then runs the same
  membership check as the others.
- `Unknown` resolves to nothing.

The lookup crosses organizations on purpose (a host names its organization
before anyone is signed in), so it runs inside `RowSecurity::bypass` and
`withoutOrganizationScope()`. A hit is cached for 60 seconds under
`org-host:<sha256(host)>`; a miss is not cached, so a host verified a moment ago
resolves at once. `RemoveOrganizationDomain` and `RecheckDomainsCommand` call
`DomainOrganizationResolver::forget()` so a removed or lost claim stops
resolving immediately. A host whose organization the user does not belong to
resolves to nothing, never to another organization of theirs.

A custom host never serves sign-in. `RedirectCustomDomainToApex`, active only in
`domain` mode, answers every path on a custom host with a 302 to the same path
and query on the host of `app.url`, except the TLS check. Returning the person to
the custom host after sign-in is not implemented. Reverse proxies ask
`DomainCheckController` (`GET /.well-known/starter-domain-check?domain=`) before
requesting a certificate; see [[operations/custom-domains]].
