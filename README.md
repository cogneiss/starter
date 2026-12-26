> **Cogneiss Starter Kit.** Originally based on
> [nunomaduro/laravel-starter-kit-inertia-react](https://github.com/nunomaduro/laravel-starter-kit-inertia-react),
> now maintained independently. It adds passkey (WebAuthn) sign-in, magic-link
> login, organizations with role-based access control, a resource spine with an
> `app:make-resource` scaffolder, and a
> [Base UI](https://base-ui.com) component layer (shadcn `base-nova`) in place of Radix.
> See [FEATURES.md](FEATURES.md) for the full list.

<p>
    <a href="https://github.com/cogneiss/starter/actions"><img src="https://github.com/cogneiss/starter/actions/workflows/ci.yml/badge.svg" alt="Build Status"></a>
    <a href="https://github.com/cogneiss/starter/releases"><img src="https://img.shields.io/github/v/release/cogneiss/starter?sort=semver" alt="Latest Release"></a>
    <a href="https://opensource.org/licenses/MIT"><img src="https://img.shields.io/badge/license-MIT-blue" alt="License"></a>
</p>

**Laravel Starter Kit (Inertia & React)** is an ultra-strict, type-safe [Laravel](https://laravel.com) skeleton engineered for developers who refuse to compromise on code quality. This opinionated starter kit enforces rigorous development standards through meticulous tooling configuration and architectural decisions that prioritize type safety, immutability, and fail-fast principles.

<p>
    <img src="docs/images/members.png" alt="Members list with search, filters and bulk actions" width="100%">
</p>
<p>
    <img src="docs/images/dashboard.png" alt="Dashboard" width="49%">
    <img src="docs/images/login.png" alt="Sign-in page" width="49%">
</p>

Screenshots are retaken weekly by `.github/workflows/screenshots.yml` (`composer screenshots` locally).

## Why This Starter Kit?

Modern PHP has evolved into a mature, type-safe language, yet many Laravel projects still operate with loose conventions and optional typing. This starter kit changes that paradigm by enforcing:

- **Fully Actions-Oriented Architecture**: Every operation is encapsulated in a single-action class
- **Cruddy by Design**: Standardized CRUD operations for all controllers, actions, and Inertia & React pages
- **100% Type Coverage**: Every method, property, and parameter is explicitly typed
- **Typed Payloads, Not Just Typed Routes**: Wayfinder types your routes; `laravel-data` plus `#[TypeScript]` types every Inertia payload, so a renamed field breaks `tsc` instead of rendering `undefined`
- **One Command Per New Model**: `php artisan app:make-resource Project` writes the model, migration, Data class, policy, action, request, controller, adapter, page and tests — all of it passing `composer test` unedited
- **Zero Tolerance for Code Smells**: Rector, PHPStan, OxLint, and Oxfmt at maximum strictness catch issues before they become bugs
- **Immutable-First Architecture**: Data structures favor immutability to prevent unexpected mutations
- **Fail-Fast Philosophy**: Errors are caught at compile-time, not runtime
- **Automated Code Quality**: Pre-configured tools ensure consistent, pristine code across your entire team
- **Just Better Laravel Defaults**: Thanks to **[Essentials](https://github.com/nunomaduro/essentials)** / strict models, auto eager loading, immutable dates, and more...
- **AI Guidelines**: Integrated AI Guidelines to assist in maintaining code quality and consistency
- **Code Knowledge Graph**: Laravel Brain indexes routes, models, events and jobs, rebuilt after every commit, so AI agents pull a request path's call chain from an index instead of burning tokens crawling files
- **An AI layer, not a chatbot**: `laravel/ai` wired into the same architecture as everything else — agents scoped to one organization, read-only tools that call `authorizeFor()`, writes that go through a single-use confirm token, untrusted text fenced before it reaches a model, and every run metered against a per-org budget. It boots and passes the full suite with zero keys configured, and no test may reach a provider ([`app/Ai/`](app/Ai), [wiki](wiki/domains/ai-layer-overview.md))
- **A UX layer, not a component dump**: A ⌘K command palette over every registered resource, and a server-driven list kit — search, faceted filters, sorting, column controls, saved views, bulk actions, CSV export and a detail drawer — where every one of those happens in a scoped query, so a foreign id is a 404 and a filtered export cannot leak another organization's rows. Plus live notifications, Precognition forms, an onboarding checklist, scanned bulk imports, brand theming and localization ([`resources/js/components/data-table.tsx`](resources/js/components/data-table.tsx), [wiki](wiki/domains/ux-list-kit.md))
- **Billing core**: the organization is the Stripe customer through Cashier, every outgoing call goes through one gateway contract, and the signed webhook route exists only while a signing secret is set, so a clone with blank keys never calls Stripe. A plan can carry a free trial (`trial_days`, one per organization), and Stripe Tax is a single switch, `BILLING_TAX_ENABLED`, off by default. A public `/pricing` page, a payment-failed notice to owners and a platform revenue page come with it ([`app/Billing/`](app/Billing), [`config/billing.php`](config/billing.php), [`app/Http/Controllers/StripeWebhookController.php`](app/Http/Controllers/StripeWebhookController.php))
- **A platform ops layer**: Per-organization API tokens (hashed, shown once) driving a registry-backed read and write API at `/api/v1`, OpenAPI docs generated from the same registry at `/docs/api`, usage logging with per-plan rate tiers, an append-only audit log, GDPR export and anonymising deletion, a `/health` endpoint, Sentry and PostHog seams that stay silent with no keys, signed outgoing webhook deliveries with retries and an SSRF guard, an enforced CSP, and a super-admin control plane built on the same list kit, where an admin can also disable and re-enable a user ([`routes/api.php`](routes/api.php), [`app/Support/ApiDocs/`](app/Support/ApiDocs), [`app/Webhooks/`](app/Webhooks), [`app/Admin/`](app/Admin))
- **Legal and consent**: terms and privacy pages with acceptance recorded at signup, and a cookie banner when analytics is configured ([`content/legal/`](content/legal), [`app/Support/Analytics/CookieConsent.php`](app/Support/Analytics/CookieConsent.php))
- **An agent guard rail**: A Claude Code `require-contract` hook that refuses a session's second `app/` file until `.work/feature_list.json` freezes acceptance criteria, a fast commit gate (phpstan, `tsc`, the tests that map to the staged files), a push gate that skips when the tree already passed, and a PR `auditor` workflow, off until you enable it ([`.claude/hooks/require-contract.sh`](.claude/hooks/require-contract.sh), [`.github/workflows/auditor.yml`](.github/workflows/auditor.yml))
- **Documentation That Fails The Build**: A linted [wiki](wiki/index.md) whose pages name the files they describe, twelve loadable skill packs, and one generated source for every agent guideline file — change a documented file without updating its page and CI goes red
- **Organizations Built In**: Fail-closed tenant scoping, membership lifecycle, and role-based access control from the first commit, instead of a security migration later
- **Two-Gate Authorization**: Every policy check pairs an ownership policy with a named permission, enforced by a test rather than by discipline
- **Full Testing Suite**: More than 2,100 tests with 100% code coverage using Pest
- **Quality Gates That Block**: Every pull request runs the tests, secret and dependency scanning, dead-code and unused-dependency detection, and axe-core over every page; the SQLite and mutation runs happen on a schedule

This isn't just another Laravel boilerplate—it's a statement that PHP applications can and should be built with the same rigor as strongly-typed languages like Rust or TypeScript.

## Getting Started

> **Requires [PHP 8.5+](https://php.net/releases/), [bun](https://bun.sh), Postgres and a code coverage driver like [xdebug](https://xdebug.org/docs/install)**. On [Herd](https://herd.laravel.com), Xdebug ships but is not loaded; [SETUP.md](SETUP.md#first-time-on-a-new-machine) has the one `php.ini` line that loads it.

The tests run on PostgreSQL. `bin/check-migrations` runs every migration up, down and up again on PostgreSQL, SQLite and MySQL, and skips MySQL when no server answers. `composer test:sqlite` reruns the tests on SQLite. Nothing runs the tests on MySQL.

Create a project with the Laravel installer, or pick it as a community starter kit in Herd's new-site wizard:

```bash
laravel new example-app --using=cogneiss/starter
```

The installer then runs `php artisan starter:install`, which asks how organizations resolve (`session`, `subdomain` or `single`), whether to keep the AI layer and whether to keep billing (Stripe). Saying no to AI (or passing `--no-ai`) removes `app/Ai`, `app/Mcp`, their routes, config, models and migrations, and the `laravel/ai` package. Saying no to billing (or `--no-billing`) removes `app/Billing`, its routes, pages, config and migrations, and the `laravel/cashier` package. The defaults keep everything. The command runs once and then deletes itself; `--dry-run` lists what it would remove.

Or clone it:

```bash
git clone https://github.com/cogneiss/starter.git example-app
```

### Initial Setup

Navigate to your project and complete the setup:

```bash
cd example-app

# Setup the project (installs, keys, migrates, seeds the role templates,
# installs the browser-test Chromium, builds, wires up the git hooks)
composer setup

# Optional: seed a user you can sign in with (test@example.com / password)
php artisan db:seed

# Start the development server
composer dev
```

While you are working, `composer test:fast` is the quick loop — parallel,
compact, stops at the first failure. `composer test` is the gate that has to
pass before you push, and the `pre-push` hook runs `composer verify` (that gate
plus dead code, unused packages, knip, the JS tests, the wiki lint, the audit
and duplication), the same command CI runs. The `pre-commit` hook fixes
formatting on staged files and checks phpstan, `tsc` and the tests that map to
them. Pulling or switching branches reinstalls dependencies when a lock file changed and
migrates when new migrations arrived, so there is no command to remember.

### What runs at commit and push

| When | What runs | Measured |
| --- | --- | --- |
| `git commit`, PHP staged | Rector, Pint, `vp fmt`/`vp lint` on staged files; phpstan (whole project); `tsc` if TypeScript is staged; Pest on the staged tests plus the mirrored `FooTest.php` of each staged `app/**/Foo.php` | about 8s for a clean one-file commit |
| `git commit`, docs only | no analysis, no tests | about 1s |
| `git push`, new tree | `composer verify`, the full gate | about 113s |
| `git push`, tree already verified | skipped; a green run on a clean tree stamps its tree hash in `verified-tree` inside the git directory. A tree that differs only in `todo/*.status.json` counts as verified | about 1s |
| after a full green push gate | `bin/recheck-todo` starts in the background, re-runs the check behind every phase of the `todo/*.status.json` files the push touched and commits the ones that changed as `chore(todo): recheck statuses`; the push does not wait for it | no added time |
| `git commit`, message `feat` touching `app/` or `resources/js/` | refused unless a `todo/*.status.json` is staged or the message has a `Todo: none` line | under 0.1s |

The skip is by tree, so an amended message, a rebase onto nothing new or a push
to a second remote reuses the stamp, and any other content change forces the full gate.
The gate checks the checked-out working tree, so push the branch you have checked
out. A source file with no mirrored test reaches the push gate before any test
sees it.

**Enforced:** `commit-msg`, `pre-commit` and `pre-push` for everyone (skipping
them is refused only for Claude Code, by `guard-gates.sh`), and the Claude Code
`require-contract` hook, which denies a session's second `app/` file until
`.work/feature_list.json` exists with a `verified_by` command on every item. It
checks the shape of that file, not the quality of the criteria, only sees Edit,
Write and MultiEdit, and fails open without `php`.
**Only instructed:** running `deepen`, then `contract`, before multi-step work,
`triage-errors` for production errors and `outcome` for standing checks. These are
rules in `AGENTS.md`, so an agent can ignore them. The PR `auditor` is advisory:
it comments and never blocks.

**Switch on CI and the auditor.** GitHub Actions are on hold and nothing
triggers either today. To enable: turn Actions on in the repository settings,
add the secret `CLAUDE_CODE_OAUTH_TOKEN` (from `claude setup-token`), set the
repository variable `AUDITOR_ENABLED` to `true`, then open a pull request whose
body has at least one row under `## Acceptance criteria` (the template is
`.github/pull_request_template.md`). Steps and reasoning:
[wiki](wiki/decisions/ci-quality.md).

If anything misbehaves, run `php artisan app:doctor` — it checks PHP, extensions,
the coverage driver, `.env`, the database, migrations, bun, the browser-test
Chromium, the Vite manifest and the generated TypeScript, and prints the command that fixes whatever failed.

### Environment

`composer setup` copies `.env.example` and everything works out of the box. The
knobs worth knowing:

| Variable                          | Default   | What it does                                                                                                             |
| --------------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------ |
| `ORGANIZATIONS_STRICT`            | `true`    | Query a scoped model with no organization bound and it throws. Set to `false` only while migrating an existing database. |
| `ORGANIZATIONS_RESOLVER`          | `session` | How the current organization is found: `session`, `subdomain`, or `single`.                                              |
| `GOOGLE_CLIENT_ID` / `_SECRET`    | empty     | Google social login.                                                                                                     |
| `GITHUB_CLIENT_ID` / `_SECRET`    | empty     | GitHub social login.                                                                                                     |
| `MICROSOFT_CLIENT_ID` / `_SECRET` | empty     | Microsoft (Entra ID) social login.                                                                                       |
| `MICROSOFT_TENANT`                | `organizations` | Who may sign in with Microsoft: `organizations` (any work or school account), a tenant id, or `common`.            |
| `ANTHROPIC_API_KEY`               | empty     | The AI layer's default provider. Blank is a supported state: agents simply have nothing to call.                         |
| `AI_FAKE`                         | `false`   | Answer every agent from a canned response instead of a provider.                                                         |

Social login stays off until you fill in a provider's keys and enable the
feature flag — see [SETUP.md](SETUP.md). The same is true of the AI layer:
with no key set the app boots, every page renders and `composer test` passes.

### Verify Installation

Run the test suite to ensure everything is configured correctly:

```bash
composer test
```

You should see 100% test coverage and all quality checks passing.

## Available Tooling

Every installed package, what it does here and where it is configured: [wiki/operations/packages.md](wiki/operations/packages.md). None needs a publish or install step.

### Development

- `composer dev` - Starts Laravel server, queue worker, log monitoring, and Vite+ dev server concurrently

### Frontend

- `bun run dev` - Vite+ dev server on its own (already included in `composer dev`)
- `bun run build` - Production build
- `bun run build:ssr` - Production build plus the SSR bundle (rendering stays off unless `INERTIA_SSR_ENABLED=true`)

### Code Quality

- `composer lint` - Runs Rector (refactoring), Pint (PHP formatting), and Oxfmt (JS/TS formatting)
- `composer test:lint` - Dry-run mode for CI/CD pipelines

### Testing

- `composer test:type-coverage` - Ensures 100% type coverage with Pest
- `composer test:types` - Runs PHPStan (Larastan) at level max, plus `tsc --noEmit`
- `composer test:unit` - Runs Pest tests with 100% code coverage requirement
- `composer test` - Runs the complete test suite (type coverage, unit tests, linting, static analysis)
- `composer test:fast` / `composer test:dirty` - Quick local loops; see [SETUP.md](SETUP.md)
- `composer test:a11y` - axe-core over every page the kit ships
- `composer test:audit`, `composer test:dead-code`, `composer test:deps`, `composer test:knip` - The other blocking CI gates
- `composer test:sqlite`, `composer test:mutate`, `composer test:evals` - The scheduled runs, on demand
- `composer test:ai` - The AI layer's tests and its architecture rules, with no provider calls
- `composer verify` - Every blocking gate in one command, the one to run before a commit

### Code knowledge graph

- `php artisan brain:scan` - Rescans the Laravel graph (routes, models, events, jobs). Runs automatically after every commit
- `php artisan brain:export-context --route=/settings/profile` - Budgeted AI context for one request path

### Maintenance

- `composer update:requirements` - Updates all PHP and Bun dependencies to latest versions

### Staying in sync with upstream

```bash
git remote add upstream https://github.com/nunomaduro/laravel-starter-kit-inertia-react.git
git fetch upstream && git merge upstream/main
```

## License

**Laravel Starter Kit Inertia React** was created by **[Nuno Maduro](https://x.com/enunomaduro)** under the **[MIT license](https://opensource.org/licenses/MIT)**. This fork is maintained by Cogneiss under the same license.
