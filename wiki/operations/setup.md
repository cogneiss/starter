---
title: Setting up a clone
status: current
supersedes: []
code_refs:
    - SETUP.md
    - .env.example
    - app/Console/Commands/DoctorCommand.php
updated: 2026-12-26
---

# Setting up a clone

`SETUP.md` is the step-by-step; this page is the shape of it and the parts people
get stuck on.

## One command

```bash
composer setup
```

That runs `composer install`, copies `.env.example` to `.env` if there is none,
generates the key, migrates, seeds the role templates, runs `bun install`,
installs the Chromium the browser tests drive, and builds the frontend. Then:

```bash
php artisan app:doctor
```

Doctor is the answer to "is it me or is it broken": PHP version, extensions,
coverage driver, `.env` and `APP_KEY`, database reachability, pending migrations,
`bun`, `node_modules`, the browser-test Chromium, the Vite manifest, stale generated TypeScript, and
writable `storage`/`bootstrap/cache`. It also runs the same six checks
`GET /health` answers with — database, cache, queue round-trip, schedule
heartbeat, disk headroom, debug mode — failing only on a hard failure, since a
degraded check still passes doctor. While `prune-check.failed` is in the git
directory, left by a red `bin/prune-check` run, doctor also fails a "Pruned-tree
run" check (`app/Console/Commands/DoctorCommand.php`). Every failure prints its
fix ([[domains/console-commands]]).

Below the failures it prints an optional section — mail transport, the pgvector
extension, AI provider keys, the AI gateway, and the file scanner, plus two PHP
runtime notes: a patch level below the one the command pins, and
`session.upload_progress.enabled` left on (the app never uses it, and it lets a
request write data into a session file). Those are
reported, never failed, because the kit is designed to run with all of them
absent. The scanner entry reads unset when `UPLOAD_SCANNER` resolves to
`NullScanner`, which is the default: a machine with no ClamAV still imports
files, it just promotes them unscanned
([[domains/ux-import-and-uploads]]).

## What needs a service

Postgres, and only Postgres ([[operations/runtime]]). Sessions, queue, cache and
mail all sit on the database or the log, so there is no Redis or SMTP to install.

```bash
php artisan ai:install
```

creates the `vector` extension in the current database, which is what retrieval
stores embeddings in ([[domains/ai-retrieval]]). It is a no-op on any connection
that is not Postgres, so running it on the commented-out SQLite setup is safe and
pointless. Skipping it costs you vector search and nothing else, and the nightly
`composer test:sqlite` run checks that ([[operations/commands]]).

AI provider keys are optional in the same way social keys are: with all three
blank the app boots, every page renders and the full suite passes, because no
test is allowed to reach a provider ([[domains/ai-evals]]).

Stripe keys are optional too: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`
and `CASHIER_CURRENCY` are blank in `.env.example`, and with them blank the Stripe
webhook route answers 404 and nothing calls Stripe ([[operations/ops-billing]]).

## Decisions a new project makes early

- **Resolver** — `ORGANIZATIONS_RESOLVER`, default `session`
  ([[domains/organization-resolvers]]).
- **Strict scoping** — leave `ORGANIZATIONS_STRICT=true` unless migrating an
  existing database ([[architecture/fail-closed-scoping]]).
- **Super admin** — `SETUP.md` has the steps; there is no UI for it on purpose.
- **Social login** — credentials in `.env` plus the feature flag; without both,
  the provider button is absent ([[features/authentication]]). Google, GitHub
  and Microsoft ship; `SETUP.md` has the Microsoft app-registration steps and
  the tenant choice. The old
  `AUTH_DRIVER` setting no longer exists; login is always password plus the
  enabled social providers.
- **Live notifications** — `BROADCAST_CONNECTION` and the Reverb block, all
  blank by default; the bell reads the database until they are filled in
  ([[operations/runtime]], [[domains/ux-realtime-notifications]]).
- **Locales** — `config/app.php` lists what the language switcher offers, and a
  key present in one locale file and missing from another fails the suite
  ([[domains/ux-i18n]]).

## Git hooks

`composer install` points `core.hooksPath` at `.githooks`, which wires up the
commit-message check ([[operations/releases]]), the fix-and-check pre-commit, the
full pre-push gate (`composer verify`, skipped when the tree already passed it, then a background recheck of the todo statuses), the dependency sync after a pull, and the Laravel Brain
rescan ([[operations/code-knowledge-graphs]]). Nothing to run by hand
([[operations/contributing]]).

The pre-push gate measures coverage, so PHP needs a coverage driver. Herd ships
Xdebug without loading it. Add it to Herd's `php.ini` (Herd → Settings → PHP →
Open php.ini) with the mode off, so it costs nothing until `composer test:unit`
sets `XDEBUG_MODE=coverage`:

```ini
zend_extension=/Applications/Herd.app/Contents/Resources/xdebug/xdebug-85-arm64.so
xdebug.mode=off
```

`php artisan app:doctor` reports a missing driver.

`SETUP.md` now describes webhook requests as carrying Standard Webhooks headers
([[operations/ops-webhooks]]). `.env.example` gained the keys listed in
[[operations/runtime]]. The signup mode is not an env key: it is set on the admin
settings page ([[operations/ops-signup-modes]]).
