---
title: Commands
status: current
supersedes: []
code_refs:
    - composer.json
    - package.json
    - tests/Feature/Docs/CommandsAreDocumentedTest.php
    - bin/bundle-budget
    - bin/check-migrations
    - phpunit.xml
    - tests/PHPStan/CognitiveComplexity/bin/report.php
    - app/Console/Commands/RecheckDomainsCommand.php
    - app/Console/Commands/SyncSeatsCommand.php
    - app/Console/Commands/SnapshotRevenueCommand.php
updated: 2026-12-27
---

# Commands

Every command lives in `composer.json` or `package.json`, and `FEATURES.md` lists
all of them. That last claim is a test, not a promise:
`tests/Feature/Docs/CommandsAreDocumentedTest.php` reads the `scripts` keys of
both manifests and every command class under `app/Console/Commands/`, and fails
naming anything `FEATURES.md` does not mention. The split that matters is
blocking versus reporting ([[architecture/fast-blocking-gates]]).

## Blocking — green on every pull request

| Command                   | Does                                                             |
| ------------------------- | ---------------------------------------------------------------- |
| `composer test`           | Lint, type coverage, PHPStan, and the tests at `--exactly=100.0` |
| `composer test:a11y`      | axe-core at level 3 over every page the kit ships                |
| `composer test:audit`     | `composer audit` plus `bun audit`, one advisory ignored by id    |
| `composer test:dead-code` | PHPStan's dead-code rules over `app/`                            |
| `composer test:deps`      | `composer-unused` — Composer packages nothing requires           |
| `composer test:knip`      | knip — unused frontend files, exports and dependencies           |
| `composer test:js`        | Vitest through `vp test` — the unit tests under `resources/js`   |
| `composer test:strict`   | PHPStan strict-rules, deprecation, ShipMonk and the in-house cognitive-complexity rule |
| `composer complexity:report` | Top functions by cognitive complexity, `-- --top=N --json [path ...]`; a report: exits 0 on success, 2 on a bad argument ([[decisions/in-house-cognitive-complexity]]) |
| `composer test:wiki`      | `wiki:lint` — dead code refs, dangling links, stale pages        |
| `composer test:migrations` | `bin/check-migrations`: every migration up, down and up again on SQLite, PostgreSQL and MySQL. MySQL is skipped when no server answers |
| `composer verify`         | `test`, migrations, dead code, deps, knip, wiki, audit and jscpd |
| `composer test:ai`        | The AI layer's tests and `ArchTest`, the loop for `app/Ai`       |

## Reporting — scheduled, never blocking

| Command                | Does                                                                             |
| ---------------------- | -------------------------------------------------------------------------------- |
| `composer test:sqlite` | The full suite against SQLite instead of Postgres, minus vector search, nightly |
| `composer test:mutate` | Mutation score over `app/`, weekly                                               |
| `composer test:evals`  | Grade prompts against real providers, weekly and on request                      |
| `bun run test:dupes`   | jscpd copy-paste report over `resources/js`, advisory                            |
| `composer sbom`        | Write `sbom.json` (CycloneDX), attached to each release                          |

The default connection is Postgres, because pgvector is where retrieval lives
([[domains/ai-retrieval]]). `test:sqlite` runs the other direction to prove the
kit still boots and passes without it — everything except vector search does.
The script passes `--exclude-group` three times, for `pgvector`, `screenshots`
and `Evals`. A flag on the command line replaces the exclude list in
`phpunit.xml`, so with `pgvector` alone the run also picked up the screenshot
tests, which rewrite the README images in `docs/images`. A comma-separated list
in one flag excludes nothing.

`test:evals` is the only command here that spends money and the only one allowed
out to a provider. It is excluded from `composer test`, skips itself with no key
configured, and runs on a schedule rather than on a pull request. A regression
fails that run and opens an issue, for the reasons in [[domains/ai-evals]].

## Local loops

| Command                                    | Does                                                      |
| ------------------------------------------ | --------------------------------------------------------- |
| `composer setup`                           | Install, key, migrate, build, from a fresh clone          |
| `composer dev`                             | Server, queue worker, log tail and Vite together          |
| `composer test:fast`                       | Parallel, compact, stops at the first failure             |
| `composer test:dirty`                      | Only the tests covering files you edited                  |
| `composer test:tia-seed`                   | Record the impact map `test:dirty` reads                  |
| `composer test:status [files]`             | Re-run every check in `todo/*.status.json`, record results; `-- --only=<id> <file>` re-runs one phase of one plan |
| `bin/bundle-budget <bytes>`                | Build, fail if the entry JS is over that many gzipped bytes |
| `composer lint`                            | Rector, Pint and the frontend formatter, applying fixes   |
| `composer update:requirements`             | Bump PHP and JS dependencies to latest                    |
| `composer typescript:generate`             | Rewrite the generated TypeScript declarations             |
| `php artisan app:make-resource <Name>`     | Scaffold a model and everything around it, tests included |
| `php artisan app:doctor`                   | Check this machine can run, test and build the app        |
| `php artisan wiki:audit`                   | Rewrite `wiki/_meta/audit.json`, the `/document` worklist |
| `php artisan resource:cache`               | Cache the resource registry for production                |
| `php artisan app:sync-permissions`         | Write the permission catalog to the database              |
| `php artisan app:expire-feature-overrides` | Drop feature overrides whose expiry has passed            |
| `php artisan ai:install`                   | Create the pgvector extension, a no-op away from Postgres |
| `php artisan ai:usage`                     | Report AI runs, tokens and spend from the audit log       |
| `php artisan app:make-onboarding-step`     | Scaffold an onboarding step and register it               |
| `php artisan brand:preview <hex> <hex>`    | Print the palette a pair of brand colours generates       |
| `php artisan uploads:prune`                | Delete expired temporary uploads and their files          |
| `php artisan api:prune-idempotency-keys`   | Delete API idempotency keys past their expiry             |
| `php artisan api:report-risk`              | Mail platform admins the API tokens worth a look (daily 07:00) |
| `php artisan agents:context`               | Write nested `AGENTS.md` files from the rules index       |

`package.json` gained `recharts`, the runtime dependency of the dashboard
activity chart; it adds no script, so the command tables are unchanged.

`composer update:requirements` bumps to latest, with one exception: `.ncurc.json`
rejects `playwright`, and `package.json` pins it at `1.65.1` because 1.66's
`run-server` exits when stdin closes, which kills the server pest-plugin-browser
depends on. Lift the pin once that is fixed upstream.

Details per command sit with the thing it operates on:
[[operations/testing]], [[operations/tooling]], [[domains/console-commands]],
[[operations/documentation]].

`domains:recheck` ([[domains/organization-domains]]) is scheduled daily in
`routes/console.php` and rechecks the TXT record of every verified organization
domain.

`billing:sync-seats` ([[operations/ops-billing]]) is scheduled daily in
`routes/console.php` and brings the billed quantity of every subscribed
organization in line with its active members. It does nothing while billing is
disabled and exits non-zero when any organization failed.

`billing:report-usage` ([[operations/ops-billing]]) is scheduled hourly at minute
5 in `routes/console.php` and reports each subscribed organization's metered
usage to Stripe. It does nothing while billing is disabled and exits non-zero
when an organization failed or a report was given up on.

`billing:snapshot-revenue` ([[operations/ops-billing]]) is scheduled at 00:10 in
`routes/console.php` and writes the day's revenue row. It does nothing while
billing is disabled, and a second run on the same day writes nothing
(`app/Console/Commands/SnapshotRevenueCommand.php`).

Four commands arrived with the platform features, all scheduled in
`routes/console.php`: `audit:verify` ([[operations/ops-audit-log]]),
`organizations:purge-archived` ([[domains/organization-archive]]),
`organizations:prune-exports` ([[operations/ops-org-export]]) and
`ai:release-stale-reservations`
([[domains/ai-kill-switch-and-reservations]]). `phpunit.xml` also sets
`PASSWORD_UNCOMPROMISED=false` and `IMPERSONATION_REQUIRE_CUSTOMER_GRANT=0` for the
suite, so the breached-password check does not call out and impersonation tests do
not need a grant unless they set one ([[domains/password-breach-check]],
[[operations/ops-support-access]]).
