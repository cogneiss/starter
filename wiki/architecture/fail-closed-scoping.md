---
title: Why organization scoping is fail-closed
status: current
supersedes: []
code_refs:
    - app/Concerns/BelongsToOrganization.php
    - app/Support/OrganizationContext.php
    - app/Exceptions/OrganizationContextMissing.php
    - config/organizations.php
    - .ai/rules/app.md
    - app/Resources/ScopedToOrganization.php
updated: 2026-12-26
---

# Why organization scoping is fail-closed

With no organization bound, a query against a scoped model throws
`App\Exceptions\OrganizationContextMissing`. It does not return every row, and it
does not return none.

## The failure mode this prevents

A tenancy bug that returns nothing is a support ticket. A tenancy bug that
returns another organization's rows is a data breach that renders correctly, gets
screenshotted, and is discovered by a customer. Silence is the expensive failure,
so `app/Concerns/BelongsToOrganization.php` refuses to build a query it cannot
scope.

The trait does two things: adds the global scope that filters by
`organization_id`, and fills `organization_id` on create. Both read from
`App\Support\OrganizationContext`, the singleton holding the current
organization.

## The escape hatches, and why they are named

- `withoutOrganizationScope()` — deliberate, greppable, and per the rule in
  `.ai/rules/app.md` it carries a comment saying why. A hand-written
  `where('organization_id', ...)` is not an escape hatch, it is a second
  implementation of the scope that will disagree with the first one. (The rule
  file gained a section on two-factor, disposable email and phone numbers; it does not
  change this one, line 11 of the rule still states the scope rule as above.)
- `runAs()` on the `OrganizationContext` singleton — binds an organization for the duration of a
  closure. This is how tests and queued jobs establish a tenant. It restores the
  previous context afterwards, so nesting is safe.
- `OrganizationContext::run()` — the same thing reached statically, for code
  that has no reason to resolve the singleton first. A queue worker keeps its
  container between jobs, so whatever the previous job bound is still bound when
  the next one starts; every job touching a scoped model rebinds through this
  rather than trusting what it inherited ([[operations/runtime]]).

## Resources without the global scope

`app/Resources/ScopedToOrganization.php` is a trait for resource definitions
whose model does not use `BelongsToOrganization`. Its `scopedToOrganization()`
takes a closure that builds the query from the bound `Organization`. With no
organization bound it runs the closure against an unsaved `Organization` to keep
the query's shape and adds `whereRaw('1 = 0')`, so the result is no rows, never
every row. It narrows with a where clause on the query the caller receives, not
by filtering afterwards. It does not throw, unlike the model scope; the file does
not say why. The resources using it today are `OrganizationResource`,
`OrganizationMemberResource` and `UserResource` in `app/Resources/Definitions`.

## The one switch, and its only use

`config/organizations.php` reads `ORGANIZATIONS_STRICT`, defaulting to `true`.
Set to `false`, an unbound scoped query returns an empty result instead of
throwing. The one situation that justifies it is migrating an existing database
that has rows predating the column. It is not a way to make a failing test pass —
a test that hits this needs `runAs()`.

The vocabulary is fixed too: user-facing text says "organization", never
"tenant".

Further reading: [[domains/multi-tenancy]] for the moving parts,
[[architecture/resolve-before-routing]] for why the binding happens where it
does.

## Two later additions

- A model that stamps its own organization before its insert hook runs
  overrides `BelongsToOrganization::stampsOrganizationOnCreate()` to return false,
  so the `creating` hook leaves it alone (`app/Concerns/BelongsToOrganization.php`).
  `Activity` does, because its audit chain needs the stored organization.
- `OrganizationContext::set()`, `forget()` and `runAs()` also keep the optional
  PostgreSQL row-level security setting in step, a second wall behind this scope:
  [[operations/ops-row-level-security]]. Archived organizations are soft-deleted,
  which this scope does not touch ([[domains/organization-archive]]).
