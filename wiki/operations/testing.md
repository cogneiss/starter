---
title: Testing
status: current
supersedes: []
code_refs:
    - tests/Pest.php
    - tests/Unit/PHPStan/CognitiveComplexityRulesTest.php
    - tests/TestCase.php
    - tests/Unit/ArchTest.php
    - tests/Browser/AccessibilityTest.php
    - tests/Feature/Console/MakeResourceEndToEndTest.php
    - tests/Feature/Console/InstallWizardPruneTest.php
    - bin/prune-check
    - phpstan-pruned.neon
    - composer.json
    - app/Console/Commands/DoctorCommand.php
    - tests/Unit/Conventions/MutationPatchesApplyTest.php
    - config/install.php
    - phpunit.xml
    - tests/bootstrap.php
updated: 2026-12-23
---

# Testing

Pest 5, covering every controller, action, rule and middleware.

## The gates

- **Coverage at `--exactly=100.0`** (`composer test:unit`). An exact match, not a
  minimum: new untested code fails, and so does code nothing reaches. That second
  half is why the coverage gate doubles as a dead-code gate.
- **100% type coverage** (`composer test:type-coverage`).
- **The cognitive-complexity extension is tested here too** — `tests/Unit/PHPStan/CognitiveComplexity*Test.php`
  score known fixtures, run PHPStan once over `tests/Fixtures/CognitiveComplexity` with small limits,
  and run the report script. The fixtures are `.php.inc`, so Pint, Rector and the normal PHPStan runs skip them.
- **Architecture presets** — php, strict, laravel, security — in
  `tests/Unit/ArchTest.php`, catching `dd()` leftovers, loose comparisons,
  non-final classes and insecure calls. The AI layer adds five rules of its own
  there: tools never touch `DB` or `ConsumeConfirmToken` (with `ProposeAction`
  the one named exemption), tools never use an outbound channel (`Http`, `Mail`,
  `Notification`, `Process`), and every agent implements `OrganizationScoped` and
  `HasMiddleware` and never reaches for `DB`, the confirm-token action or the
  invitation action ([[domains/ai-agents-and-tools]]). A separate rule keeps
  controllers from being called by anything else — a controller is an endpoint,
  not a service — with `App\Http\Controllers\Concerns` ignored, because a trait
  exists to be used and only controllers use it.
- **Accessibility** — `tests/Browser/AccessibilityTest.php` runs every page the
  kit ships through axe-core with `assertNoAccessibilityIssues(level: 3)`, so
  minor and best-practice violations fail too. The UX surfaces are in that sweep:
  the command palette open, a data table with its filter bar and detail drawer,
  the notification panel, the onboarding checklist and the import screens. A
  starter kit's accessibility defects are inherited by every application built on
  it, which is why this one is blocking rather than advisory.

## Proving a test guards something

A green test proves nothing on its own when the same person wrote the test and
the thing it tests. `tests/Mutations/*.patch` holds a one-line disabling of each
control that matters — a policy check, an organization scope, a URL serializer, a
locale key check — and `bin/prove-control.sh <patch> <filter>` applies it, runs
that filter, and fails if the suite stays green. The patch is reverted either
way, and the script refuses to run against a dirty tree.

A patch written against an older version of its file stops applying, and then
the proof cannot be run. `tests/Unit/Conventions/MutationPatchesApplyTest.php`
runs `git apply --check` on every patch, so a patch that has drifted fails the
suite. It shows that a patch applies, not that its test still goes red;
`bin/prove-control.sh` decides that. `starter:install --no-ai` deletes the
patches for the files it deletes (`config/install.php`), and
`tests/Feature/Console/InstallWizardPruneTest.php` checks that the patches left
in the pruned copy still apply.

## How tests run

Parallel, with frozen time, faked sleep, and stray HTTP and process calls blocked
by default — `tests/Pest.php` and `tests/TestCase.php`. A test that reaches the
network fails immediately instead of becoming a flake that only fails in CI.

When a test genuinely needs a subprocess, it constructs the Symfony process
directly rather than going through the facade the ban covers, and says why in a
comment.

The same ban covers providers. `tests/Pest.php` walks every class in
`app/Ai/Agents` before each test under `Feature/Ai` and calls
`Ai::fakeAgent($agent)->preventStrayPrompts()` with no scripted answer, so a test
that forgets to script its own fake throws rather than dialling out. Central
rather than per-file, because the failure mode of forgetting is a real charge on
a real key ([[domains/ai-evals]]).

`tests/Pest.php` also carries the helpers a dozen tests would otherwise copy:
the UX suites share `resourceSearchDefects()`, `motionStyles()`,
`ownerBeforeOnboarding()`, `uploadedImport()` and `runImport()`, and the
platform-ops suites share `apiBearer()` for a live token and its Authorization
header, `fakeWebhookDns()` so a webhook test never resolves a real hostname,
and `frictionToken()` for the timed token a public form's own submit carries.

The suite runs in parallel, so no test writes into the checkout. The few that
share a file on disk take a named lock from `withRepositoryLock()`; for example,
`withWikiWorklistLock()` covers `wiki/_meta/audit.json`. The resource
generator's end-to-end test, `tests/Feature/Console/MakeResourceEndToEndTest.php`,
works in a temporary copy of the repository and runs the generated tests there.
The copy comes from `checkoutCopy()` in `tests/Pest.php`, which
`tests/Feature/Console/InstallWizardPruneTest.php` shares to prune a copy and boot it.
The copy has the source files, with vendor packages linked rather than copied.
Composer's autoloader, the bin proxies and Pest are real copies, because each
finds the autoloader from its own real path. A worker booting meanwhile never
sees a half-generated application.

Two pest runs can share the checkout safely, browser tests included.
pest-plugin-browser records its Playwright server in a state file, and every
top-level pest process deletes that file when it exits. With the plugin's
default path, one file per checkout, a targeted run beside `composer test`
(or a test that runs pest in a copy) took the file away from the gate's
workers mid-run. `tests/bootstrap.php` points `PEST_BROWSER_STATE_FILE` at a
file named after the run's process id in the system temp directory, and the
parallel workers inherit it.

The suite never depends on a running Vite dev server: `phpunit.xml` sets
`INERTIA_SSR_ENABLED=false`, so an Inertia response never calls the dev server's
SSR endpoint, and a test that asserts the production CSP points Vite at a hot
file that does not exist.

Scoped models need an organization bound: use `resolve(OrganizationContext::class)->runAs()`
([[domains/multi-tenancy]]). Use factory states before hand-building a model —
`UserFactory` ships `unverified()` and `withoutTwoFactor()`, and `db:seed` creates
`test@example.com` / `password` for local sign-in.

## Local loops

| Command                  | Runs                                          |
| ------------------------ | --------------------------------------------- |
| `composer test:fast`     | parallel, compact, stops at the first failure |
| `composer test:dirty`    | only tests covering files you edited          |
| `composer test:tia-seed` | records the impact map `test:dirty` reads     |

Test Impact Analysis is enabled locally only — `tests/Pest.php` calls
`pest()->tia()->locally()`. CI runs everything
([[architecture/fast-blocking-gates]]).

## Scheduled runs

`composer test:sqlite` reruns the tests on SQLite in memory nightly, minus the
`pgvector` group. Postgres is the default everywhere now
([[operations/runtime]]), so the scheduled run checks the other direction: that a
fork which wants no Postgres still gets everything except vector search. The two
engines disagree on UUID keys, JSON columns, unordered `ORDER BY` and
case-sensitive `LIKE`, which is what that run catches. Mutation testing runs
weekly and never blocks: coverage says a line ran, the mutation score says a test
failed when that line was broken, and gating on the score teaches people to write
tests that satisfy the mutator ([[operations/ci]]).

## Pruned trees

`starter:install` removes layers, and what is left has to work. The test
`a pruned tree passes every gate` in
`tests/Feature/Console/InstallWizardPruneTest.php` prunes a copy three ways
(`no-ai`, `no-billing`, `no-ai+no-billing`). On each copy it checks that no file
names a symbol of a pruned layer, the routes and env keys of that layer are
gone, every artisan command named in the `composer.json` scripts still exists,
Pint, the dead-code analysis and PHPStan with `phpstan-pruned.neon` pass, the
committed data types are current straight after the install, the regenerated
route and data types pass `tsc`, a few feature tests (`DoctorTest` among them)
pass on SQLite, and no part of this gate is left behind.

It takes minutes, so it is in the `prune` group, which `phpunit.xml` excludes.
`composer test:prune` (`composer.json`) runs the group. `bin/prune-check` runs
the same command with its own database, `testing_prune` (the default database
when it cannot create one), in the background when given `--detach`, logs
to `prune-check.log` in the git directory and leaves `prune-check.failed` there
when the run is red. `php artisan app:doctor` reports that marker
(`app/Console/Commands/DoctorCommand.php`).

The copy links most of `vendor/` to this checkout, so a removed package still
autoloads there. Only the symbol search finds a reference to it.
`phpstan-pruned.neon` includes `phpstan.neon` and ignores unmatched
`ignoreErrors` entries, so an entry that names a file a prune deletes cannot
fail the gate. The kit's own PHPStan run does not use it.

A file that depends on a layer without naming one of its `symbols` in
`config/install.php` passes the symbol search. A table name is such a case, so
the AI tables are listed as symbols: the `ai_*` tables, `agent_conversations`
and `agent_conversation_messages`.

## Added with the platform features

- `phpunit.xml` sets `PASSWORD_UNCOMPROMISED=false` so no test calls HIBP, and
  `IMPERSONATION_REQUIRE_CUSTOMER_GRANT=0` so impersonation tests do not need a
  grant unless they create one ([[domains/password-breach-check]],
  [[operations/ops-support-access]]).
- `tests/Pest.php` gained `docReferenceProblems()`, the resolver behind two
  stale-path tests ([[operations/doc-reference-lint]]).
- `tests/Unit/ArchTest.php` ignores `Activity` and the `App\Http\Requests`
  namespace in the strict preset (the audit model's insert override is protected
  because Eloquent's is).
- `config/install.php` lists the new AI-layer files (reservations, proposals) so the
  install wizard prunes them with the layer.
- Tests in group `pgsql` need a PostgreSQL connection, and the row-security feature
  test also needs the `starter_rls_probe` role ([[operations/ops-row-level-security]]).
- Convention tests now guard hidden characters and `.mcp.json`
  ([[architecture/instruction-integrity]]) and hex and duration literals
  ([[domains/ux-convention-tests]]).
