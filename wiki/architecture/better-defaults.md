---
title: Better defaults from Essentials
status: current
supersedes: []
code_refs:
    - config/essentials.php
    - tests/Pest.php
    - tests/Unit/Conventions/MassAssignmentBoundaryTest.php
    - tests/Feature/ListQueryBudgetTest.php
    - app/Resources/Definitions/OrganizationMemberResource.php
updated: 2026-12-23
---

# Better defaults from Essentials

`nunomaduro/essentials` turns on the settings most Laravel applications end up
enabling by hand, configured in `config/essentials.php`. That file overrides one setting
(`Unguard`, set to `true`); every other behaviour below is the package's own
default, and the defaults themselves are not defined in this repository.

On by default:

- Strict models — no lazy loading, no silently discarded attributes.
- Automatic eager loading, and aggressive prefetching.
- Immutable dates.
- Unguarded models (the form requests are the boundary, not `$fillable`).
  `tests/Unit/Conventions/MassAssignmentBoundaryTest.php` keeps that boundary
  real: it fails if a controller or action reads raw request input such as
  `$request->all()` or `$request->except()`.
- Destructive command prohibition in production.
- Forced HTTPS outside local.
- A default password for factories.
- Blocked stray HTTP requests and faked sleep in tests.

## Why these and not a curated subset

Each one converts a class of runtime surprise into an immediate failure: an N+1
becomes an exception in development instead of a slow page in production, a typo
in an attribute name throws instead of being dropped, a `migrate:fresh` against
production is refused. The cost of each is a stricter local loop, which is where
you want the cost.

Two kinds of per-row query get past both lazy-loading defaults. One is an explicit
`loadMissing()` on a single model: Spatie's `getRoleNames()` is one, and it cost
the members screen one roles query per row until
`app/Resources/Definitions/OrganizationMemberResource.php` eager-loaded
`user.roles`. The other is a per-row `count()` or `exists()`. Neither throws, so
`tests/Feature/ListQueryBudgetTest.php` checks the outcome instead: a list
screen must send as many queries for a full page as for one row.

Two of them shape how tests are written: stray HTTP is blocked and sleep is
faked. `tests/Pest.php` extends that with frozen time and blocked stray process
calls, so a test that reaches the network or the shell fails loudly rather than
becoming flaky later. Its `beforeEach` also sets `Cashier::$calculatesTaxes` to
false before every test. When a test genuinely needs a subprocess — rendering the
agent guideline files, for instance — it constructs the Symfony process directly
rather than going through the facade the ban applies to.

## The same default, extended to providers

Blocked stray HTTP does not cover an AI provider, which speaks through the SDK's
gateway rather than the `Http` facade, so `tests/Pest.php` adds the equivalent:
every agent under `app/Ai/Agents` is faked before each test in `Feature/Ai` with
`preventStrayPrompts()`, no scripted answer attached. A test that forgets its own
fake throws instead of dialling a provider and spending money. It is central for
the same reason the HTTP ban is — the per-file version is the one someone forgets
in the file that matters.

## Shared setup lives in the same file

`tests/Pest.php` also holds the helpers a whole area of the suite would
otherwise copy: `resourceSearchDefects()` judges every resource definition's
`searchable()`, `sortable()` and `recordLabel()` against the real schema,
`motionStyles()` runs the shipped TypeScript motion module through Bun and
reports what it emits, and `ownerBeforeOnboarding()`, `uploadedImport()` and
`runImport()` build the states the onboarding and import tests start from, and
`checkoutCopy()` builds the throwaway copy of the repository that the resource
generator and install wizard tests change, and `docReferenceProblems()` resolves the
paths, artisan commands and composer scripts a markdown file cites
([[operations/doc-reference-lint]]). Each
one is central for the reason the bans are: the per-file copy is the one that
drifts.

`motionStyles()` constructs the Symfony process directly, because the facade is
faked for the full suite and this helper genuinely has to run a program.

`tests/Evals/` is the deliberate exception, and the only one. `tests/Pest.php`
groups it `Evals` and says it only runs under `--evals`. Its `beforeEach` skips
the test unless the provider of the `cheap` tier in `config/ai.php` carries a
key, so a key for some other provider is not enough, and it points the eval judge
at that same provider and model. The suite also uses `RefreshDatabase`
([[domains/ai-evals]]).

Runtime driver choices are separate; see [[operations/runtime]].
