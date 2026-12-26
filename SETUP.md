# Development Setup

## First time on a new machine

Everything after these steps is automated. On macOS with
[Herd](https://herd.laravel.com) (PHP 8.5) and [bun](https://bun.sh):

1. Load Xdebug so the coverage gate can run. Herd ships it without loading it.
   Open Herd → Settings → PHP → Open php.ini and append:

    ```ini
    zend_extension=/Applications/Herd.app/Contents/Resources/xdebug/xdebug-85-arm64.so
    xdebug.mode=off
    ```

    The mode stays off, so it costs nothing until `composer test:unit` sets
    `XDEBUG_MODE=coverage`. `php -m | grep -i xdebug` confirms it loaded.

2. Start Postgres and create the database:

    ```bash
    herd services:start postgresql
    psql postgres://127.0.0.1:5432/postgres -U postgres -c 'CREATE DATABASE starter;'
    ```

3. Run `composer setup`, then `php artisan app:doctor`. Doctor names anything
   still missing and prints the fix.

## Prerequisites

```bash
composer install   # also wires up the shared git hooks
bun install
```

Laravel Brain ships as a dev dependency, so `composer install` already has it.

## Two ways to start work

| Situation                   | Run                                                                                                                             |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| Fresh clone, once           | `composer setup` — install, `.env`, key, migrate, seed the role templates, `bun install`, browser-test Chromium, build.         |
| Every day after that        | `php artisan dev` (or `composer dev`) — server, queue worker, log tail and Vite together, killed as a group when you stop them. |
| Something behaves strangely | `php artisan app:doctor` — checks this machine can run, test and build the app.                                                 |

There is no `bin/setup`, no Sail and no devcontainer, on purpose. Each would be a
third way to start the app that has to be kept in step with the two above, and
`app:doctor` already answers the question they exist to answer. Do not add one.

## Git hooks

`composer install` runs the `hooks:install` script, which points git at the
committed hooks in `.githooks/`:

```
git config core.hooksPath .githooks
```

Nothing else to do. To verify: `git config core.hooksPath` should print
`.githooks`.

| Hook            | Runs                                                                                                                                       |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| `pre-commit`    | Rector, Pint, `vp fmt` and `vp lint --fix` on staged files, then re-stages them. A partially staged file is only checked, never rewritten. |
| `commit-msg`    | Rejects a subject that is not a conventional commit.                                                                                       |
| `pre-push`      | The full gate, `composer verify`: `composer test` (lint, types, strict PHPStan, type coverage, unit), migrations, dead code, unused packages, knip, JS tests, wiki lint, audit, duplicate code. A few minutes; needs Xdebug loaded.    |
| `post-merge`    | `composer install` or `bun install` when `composer.lock` or `bun.lock` changed; `php artisan migrate` when `database/migrations` changed.  |
| `post-checkout` | The same sync on a branch switch.                                                                                                          |
| `post-commit`   | Laravel Brain rescan and wiki audit, below.                                                                                                |

After every commit, `.githooks/post-commit` runs `php artisan brain:scan` so the
Laravel graph in `storage/app/laravel-brain/` stays in sync with the code. It
runs in the foreground because it needs the app booted, and finishes in under a
second. The output is covered by Laravel's own `storage/app/.gitignore`.

## Regenerating the AI guidelines

`boost.json` records which agents and skills are installed. To refresh the
generated guideline and skill files after a Boost or package upgrade:

```bash
php artisan boost:install --guidelines --skills --no-interaction
```

Pass both flags. `--guidelines` on its own drops the "Skills Activation" section
from `AGENTS.md`; adding `--skills` puts it back.
`php artisan boost:update` also works and preserves that section.

## The documentation loop

`wiki/**` holds the long-form documentation, and each page lists the files it
describes in its `code_refs` frontmatter. Two commands act on that:

| Command                  | Blocks | Does                                                                               |
| ------------------------ | ------ | ---------------------------------------------------------------------------------- |
| `php artisan wiki:lint`  | Yes    | Five rules, run in CI as `composer test:wiki`. Documented in `wiki/_meta/lint.md`. |
| `php artisan wiki:audit` | No     | Rewrites `wiki/_meta/audit.json`, the worklist of pages that need work.            |

The loop is: commit as usual, `.githooks/post-commit` refreshes the audit, and
`php artisan app:doctor` prints the counts. When it reports stale or
undocumented pages, run `/document` — it reads the worklist, rereads the code
and rewrites the pages.

**`wiki:lint` blocks on stale pages: change a file that a page names in
`code_refs` without updating that page and CI is red until you fix it — run
`/document`.** Staleness is judged from git, comparing when the page was last
updated against when its cited files last changed. That means bumping a page's
`updated:` date without reading the page also clears the gate, and leaves a wrong
claim in the wiki with a green build over it. Do not do that; it is the one way
this gate can be defeated silently.

Pages are superseded, never deleted: a page that no longer applies gets
`status: superseded` and the page replacing it lists the old one in `supersedes`,
so the reasoning stays readable.

### Which layer does new guidance go in

Three layers, and a fact belongs to exactly one of them:

| Layer                | Holds                                                                  | Add here when                                               |
| -------------------- | ---------------------------------------------------------------------- | ----------------------------------------------------------- |
| `.ai/rules/*.md`     | Terse, imperative constraints, loaded whenever a matching file is open | it must hold every time a file matching the glob is touched |
| `.ai/skills/<name>/` | Procedures — do X, then Y, in this order — loaded on demand            | it is how to carry out a task in one domain                 |
| `wiki/**`            | Reasoning, alternatives, what was rejected                             | it explains why, and is too long to be a rule               |

Skills are authored in `.ai/skills/<name>/SKILL.md` and published into the agent
directories by the `boost:install` run above; edit the source, never the
published copy. New rule files need a row in `.ai/rules/index.md`. The full
version of this split is in [`wiki/index.md`](wiki/index.md).

## Using Laravel Brain

`.ai/rules/general.md` routes AI agents to the CLI before they search the
codebase file by file; every agent reads that file automatically. The same
command is useful by hand:

```bash
# Leading slash on the URI is required; without it the command silently dumps
# the whole project instead.
php artisan brain:export-context --route=/settings/profile --budget=2000
```

If it complains the graph is stale or missing, rebuild it with
`php artisan brain:scan --no-interaction`.

Laravel Brain also serves an interactive viewer at `/_laravel-brain` (dev only).
Do not run `brain:generate-rules` — it writes a project snapshot into `CLAUDE.md`
and friends, which goes stale on the next commit and is re-read every turn.
`.ai/rules/general.md` is the routing surface instead.

## Organizations

### Choosing a resolver

`ORGANIZATIONS_RESOLVER` decides how a request finds its organization. All three
implement `App\Auth\Contracts\OrganizationResolver`, so switching is one env
value and nothing else.

| Value               | How it resolves                                                                              | What changes for you                                                                                                                                                                           |
| ------------------- | -------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `session` (default) | The organization the user last switched to, stored on the user as `current_organization_id`. | Nothing. The switcher in the sidebar sets it.                                                                                                                                                  |
| `subdomain`         | The first host label — `acme.example.test` resolves the organization with slug `acme`.       | You need wildcard DNS, a wildcard certificate and `SESSION_DOMAIN`. Sign-up and invitation acceptance still happen on the apex, so route those deliberately.                                   |
| `single`            | The only organization in the database.                                                       | Only for apps that will never have a second one. The switcher stays hidden.                                                                                                                    |

In `subdomain` mode the switcher sends the browser to the chosen organization's
host. A member who lands on a host that binds no organization, such as the main
host, is redirected to their own. Set `SESSION_DOMAIN` to the parent domain (for
example `.example.test`): without it a user has to sign in again on every subdomain.

### `ORGANIZATIONS_STRICT`

Leave it `true`. A query against an organization-scoped model with no
organization bound then throws `OrganizationContextMissing` instead of returning
every row in the table — a loud failure in a console command beats a silent
cross-organization leak in a request.

`false` turns that throw into an empty result set. The only good reason to set
it is migrating an existing database, where old code still queries scoped models
before the context is wired up. Turn it back on when the migration is done.

### Making yourself a super admin

Impersonation is limited to super admins, and the flag is not exposed in the UI:

```bash
php artisan tinker --execute 'App\Models\User::query()->where("email", "test@example.com")->update(["is_super_admin" => true]);'
```

Impersonation also sits behind a feature flag, off by default. For local work:

```dotenv
FEATURE_IMPERSONATION_ENABLED=true
```

## Social login

Off until you configure a provider and turn the flag on. Google, GitHub and
Microsoft ship wired; adding another Socialite provider is a `config/services.php` entry, its
name in `EnabledSocialProviders::PROVIDERS`, and a rule in
`LinkSocialAccount::vouchesFor()` saying how it proves the email is verified.

1. Register an OAuth app with the provider and set the callback URL to
   `https://your-app.test/auth/{provider}/callback` — for example
   `https://starter.test/auth/google/callback`. The paths are already in
   `config/services.php`.
2. Put the credentials in `.env` (never in `.env.example`, never in git):

    ```dotenv
    GOOGLE_CLIENT_ID=...
    GOOGLE_CLIENT_SECRET=...
    ```

3. Enable the feature:

    ```dotenv
    FEATURE_SOCIAL_LOGIN_ENABLED=true
    ```

    Per-organization overrides live in the `feature_overrides` table and win over
    the env default; `php artisan app:expire-feature-overrides` clears the ones
    that have expired.

An OAuth identity whose email matches an existing **verified** account links to
that account rather than creating a second one, so a user who signed up with a
password can start using Google later without losing anything. If the local
account has not verified its email, linking is refused — anybody can sign up
with somebody else's address, and auto-linking would hand them the account.

### Microsoft (Entra ID)

Microsoft ships wired as well, with one rule of its own: a tenant administrator
can put any address on an account, so the email counts only when the signed ID
token says its domain is verified (`xms_edov`). Without that claim every new
sign-in is refused.

1. In Entra, register an app. Choose single tenant or multitenant to match
   `MICROSOFT_TENANT` (`organizations` by default: any work or school account;
   a tenant id limits sign-in to one company; `common` adds personal accounts).
   Any other value, a tenant domain name included, refuses every sign-in.

    Avoid `common`. For a personal Microsoft account, and for an address
    that signed in with a one-time passcode, `xms_edov` does not mean a domain
    owner vouches for the address. The code therefore never links a personal
    account (tenant `9188040d-6c67-4c5b-b112-36a304b66dad`) to an existing
    account by email: it can create a new account or sign in a returning
    identity, nothing more. Use `organizations` or a tenant id unless you
    need personal accounts.

2. Add the redirect URI `${APP_URL}/auth/microsoft/callback`, for example
   `https://starter.test/auth/microsoft/callback`. It is built from `APP_URL`,
   so it does not change with the host the visitor came from.

    Start sign-in on the `APP_URL` host. The session cookie belongs to the host
    that set it unless `SESSION_DOMAIN` is set, so a flow started on an
    organization subdomain or custom domain stores its state where the
    `APP_URL` callback cannot read it. That callback is then refused and the
    person lands on the login page with a message. Nothing is signed in. A
    `SESSION_DOMAIN` that covers the subdomains is the other fix; custom
    domains cannot share a cookie. Not run in a browser: the cookie behaviour
    is asserted in `SocialAuthControllerTest`, the cross-host callback is
    reasoned from it. Google and GitHub callbacks resolve against `APP_URL` too,
    so start those there as well.

3. Create a client secret.
4. In the app manifest, add the optional claims `email` and `xms_edov` to the
   **ID token** (`optionalClaims.idToken`). Never set `acceptMappedClaims`:
   Microsoft documents that on a multitenant app it lets other tenants create
   claims-mapping policies, which could put `xms_edov` under a hostile
   tenant's control.
5. Put the values in `.env`:

    ```dotenv
    MICROSOFT_CLIENT_ID=...
    MICROSOFT_CLIENT_SECRET=...
    MICROSOFT_TENANT=organizations
    ```

## Billing prices

Billing stays off until `STRIPE_SECRET` is set. The public `/pricing` page does
not ask Stripe what a plan costs. It shows the amounts from `.env`, per member,
in micros (1000000 is one unit of `CASHIER_CURRENCY`):

```dotenv
BILLING_PRO_AMOUNT_MICROS_MONTHLY=
BILLING_PRO_AMOUNT_MICROS_YEARLY=
```

A blank value reads "Price shown at checkout". Nothing compares these with the
Stripe price, so change both together. The revenue page at `/admin/revenue` uses
the same amounts.

Metered usage stays off while these three are blank. Set the event name of the
Stripe Billing Meter, then the Pro plan's usage price for each interval you
sell (a yearly plan needs a yearly usage price):

```dotenv
STRIPE_METER_API_REQUESTS=
STRIPE_PRICE_PRO_API_REQUESTS_MONTHLY=
STRIPE_PRICE_PRO_API_REQUESTS_YEARLY=
```

`php artisan billing:report-usage` then runs hourly and sends each subscribed
organization's API request count to Stripe, remote MCP calls included. The
"Metered usage" section of `wiki/operations/ops-billing.md` says what is counted
and what happens when Stripe cannot be reached.

## The UX layer's optional pieces

Everything the UX layer ships works with an empty `.env`. Four pieces get better
when you configure them, and each one degrades to something honest rather than
failing.

### Live notifications

The bell polls the database by default. Point `BROADCAST_CONNECTION` at Reverb
and the same notifications arrive over a websocket instead:

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=
```

`.env.example` carries those plus the host, port and scheme, and the four
`VITE_REVERB_*` variables the browser build reads. Run `php artisan reverb:start`
alongside `composer dev`. With `BROADCAST_CONNECTION` unset the bell falls back
to reading the database, so nothing breaks on a machine that never starts Reverb.

### Scanning uploads

Uploads land as temporary records and are scanned before they are promoted to
real files. With nothing configured the kit uses `NullScanner`, which promotes on
trust. That is a deliberate default for local work and it is reported rather than
hidden: `php artisan app:doctor` reports the active scanner and says that
uploads are promoted unscanned.

```dotenv
UPLOAD_SCANNER=clamav   # config/uploads.php maps it to ClamAvScanner
UPLOAD_TTL_HOURS=24     # how long an unpromoted upload survives
```

Set that on anything that takes files from people you do not know and the same
pipeline starts rejecting infected files without a line of application code
changing. `php artisan uploads:prune` deletes temporary uploads whose retention
window has passed, along with their files.

### Locales

`config/app.php` holds `supported_locales`. Add a locale there, add the matching
directory under `lang/`, and the suite fails until every key exists in every
locale — a half-translated locale never reaches a user. `App\Http\Middleware\SetLocale`
picks the locale from four sources in order: the signed-in user's stored
preference, the session, the browser's `Accept-Language`, and the application
default. Every one of them is filtered through `supported_locales`, so a
preference for a locale you later drop lands on the default rather than on a
half-translated screen.

### Where list and preference state lives

Three different places, on purpose:

- **The URL** holds anything that describes what is on screen: search, filters,
  sort, page and visible columns. That is what makes a screenshot-worthy list a
  link you can send someone.
- **localStorage** holds machine-local preferences that would be noise in a
  shared link: hidden columns and column widths per table, and the appearance
  toggle. An unreadable entry is treated as no entry — a corrupted preference is
  not worth a broken table.
- **The database** holds anything that should follow the person to another
  machine: saved searches, the onboarding checklist, the locale on their user
  record.

### Forms

Forms validate live through Precognition against the same form request the
submit uses. Nothing to configure; it is worth knowing because it is the reason
no validation rule is written in TypeScript.

## The platform layer

Like the UX layer, everything here works with an empty `.env` and degrades
honestly when unconfigured.

### API tokens and the read API

Members create per-organization API tokens from settings. The plaintext value
is shown once and stored hashed — losing it means creating a new token, which
is also how rotation works: create the replacement, deploy it, revoke the old
one. Tokens authenticate the read-only API at `/api/v1`, and every request
resolves its organization from the token, never from a header.
`php artisan tokens:prune` deletes revoked and expired tokens past the
retention window.

### Rate tiers and usage

Every API request is logged and counted against a per-plan rate tier from
`config/api.php`. An organization's tier comes from the `api-rate-tier`
Pennant feature; with no override it uses the `default` tier. The usage
dashboard in settings reads the same log rows, and
`php artisan api:prune-logs` trims them past the retention window.

### Webhooks

Each webhook endpoint gets a signing secret, shown once at creation. Deliveries
carry Standard Webhooks headers (`webhook-id`, `webhook-timestamp`, `webhook-signature`) signed with that secret.
Webhook secret rotation works the same way as token rotation: create a new
endpoint (which mints a fresh secret), point your consumer at it and verify
deliveries arrive, then deactivate the old endpoint. There is no in-place
secret change — a secret lives and dies with its endpoint.

### Health

`/health` answers with database, queue, cache and scheduler checks — point
your uptime monitor at it. The scheduler check reads the `health-heartbeat`
task in `routes/console.php`, so it fails honestly when the scheduler stops.

### Error reporting and analytics

Sentry and PostHog are seams, not dependencies. Both stay silent until their
keys exist:

```dotenv
SENTRY_DSN=
POSTHOG_KEY=
```

With the keys blank the app boots, reports nothing, and the suite never makes
a network call.

### The admin area

The control plane at `/admin` sits behind the `platform` ability, granted only
to super admins — everyone else gets a 404, not a 403, so the URL does not
even confirm the area exists.

## Adding a model

Run the generator. Do not hand-write the files — there are ten of them across as
many conventions, plus a 100% coverage gate, and the guards below expect exactly
what the generator emits.

```bash
php artisan app:make-resource Project
```

That writes the model, migration, factory, Data class, policy, action, form
request, controller (`create`/`store`), resource adapter, the create page, four
tests, the route line and the permission entry. It passes `composer test` as
generated, before you have touched anything. Then:

1. Add your columns to `database/migrations/*_create_projects_table.php` and run
   `php artisan migrate`.
2. Add the matching fields to `app/Data/ProjectData.php` and to the factory.
3. Run `composer typescript:generate` and commit
   `resources/js/types/generated.d.ts` with the rest of the change.
4. Check the route the generator appended to `routes/web.php` sits in the
   middleware group you want.

`--dry-run` lists what it would write and touches nothing. `--force` overwrites
existing files. `--no-migration` skips the migration for a model whose table
already exists.

### Generated TypeScript

`resources/js/types/generated.d.ts` is committed on purpose: CI, your editor and
a fresh clone all get the payload types without running a build step, and a stale
file shows up as a diff in review rather than as `undefined` in the browser.
Regenerate it whenever you add, rename or remove a field on anything in
`app/Data` — `composer lint` does it for you, and `php artisan app:doctor` fails
if the committed copy no longer matches the PHP.

### When a convention guard fails

The guards live in `tests/Unit/Conventions/ConventionTest.php` and each failure
message names the fix.

| Guard | Fires when                                            | Fix                                                                |
| ----- | ----------------------------------------------------- | ------------------------------------------------------------------ |
| G1    | A model in `app/Models` has no factory                | Write the factory, or allowlist under `models_without_factory`     |
| G4    | A class in `app/Data` is missing `#[TypeScript]`      | Add the attribute — without it the type never reaches the frontend |
| G5    | A model has no adapter in `app/Resources/Definitions` | `php artisan app:make-resource <Name>`, or allowlist it            |

Allowlisting is legitimate — an append-only audit table has no adapter because
nothing ever links to a row. Do it properly, in `config/conventions.php`, keyed
by class with a real sentence as the value:

```php
'non_resource_models' => [
    LoginHistory::class => 'Append-only audit table, read through UserData, never linked.',
],
```

Never edit a guard to make it pass, and never lower the coverage threshold. The
reason string is the whole point: a reviewer can tell a decision from an escape
hatch, and a stale exception reads as stale.

## Everyday commands

```bash
composer dev            # server + queue + logs + vite
composer test           # lint, type coverage, static analysis, unit tests
composer lint           # rector + pint + frontend lint
php artisan app:doctor  # is this machine able to run, test and build the app
```

## Faster local test loops

```bash
composer test:fast      # parallel, compact, stops at the first failure
composer test:dirty     # only the tests covering files you have edited
composer test:tia-seed  # record the map the two above rely on
```

`test:fast` reprints the failing test names after the diff output, so a long
run does not bury them.

Which one when: `test:fast` while you are working, `test:dirty` after a focused
change to one area, and `composer test` before you push — that last one is the
gate CI runs, and it is the only one that proves anything.

### Test impact analysis

Pest records which test touches which source file, then reruns only the tests a
change can actually break. It is enabled for local runs only — `tests/Pest.php`
calls `pest()->tia()->locally()` — because CI has no reason to trust a map it
did not build. **Every CI job runs the full suite.** Nothing here can cause a
test to be skipped on a pull request.

The map lives in `~/.pest/tia`, outside the repository, so there is nothing to
gitignore and nothing to commit. It is machine-specific and rewritten on every
run.

Seed it once with `composer test:tia-seed`. That takes a couple of minutes: it
runs the whole suite with a coverage driver attached, so on Herd it needs
`herd coverage composer test:tia-seed`. It runs serially on purpose — a
parallel seed races `MakeResourceEndToEndTest`, which writes real files into
`app/` and deletes them again while the arch preset is walking `app/` in
another worker.

A map goes stale when you check out a branch that touched files you have never
run the tests for; `--dirty` then reports fewer tests than it should. Reseeding
is the fix. `main` publishes a fresh map from the `tia-baseline` workflow as an
artifact, so `pest --tia --baselined` can fetch one instead of building it.

## The database, pgvector, and running without them

`DB_CONNECTION=pgsql` is the default. Retrieval stores embeddings in a `vector`
column, and pgvector only exists on Postgres. Herd ships Postgres, so locally:

```bash
herd services:start postgresql
psql postgres://127.0.0.1:5432/postgres -U postgres -c 'CREATE DATABASE starter;'
php artisan ai:install
php artisan migrate
```

`php artisan ai:install` creates the `vector` extension in the current database.
It is a no-op on any connection that is not Postgres, and CI gets the same thing
from the `pgvector/pgvector:pg17` service image — a plain `postgres:17` has no
extension to create and fails at migrate time.

Skipping pgvector costs vector search and nothing else. `.env.example` keeps the
SQLite pair commented out for that case, and the `nightly` workflow proves it
keeps working:

```bash
composer test:sqlite
```

That runs the suite on SQLite in memory without the `pgvector` group, and
without the `screenshots` and `Evals` groups that `phpunit.xml` leaves out of
every run.
It is also the check that catches the disagreements between the two engines —
UUID primary keys, JSON columns, `ORDER BY` without a tiebreaker, case-sensitive
`LIKE` — which is why it is scheduled rather than blocking.

Provider keys are optional in the same way. With `ANTHROPIC_API_KEY`,
`OPENAI_API_KEY` and `GEMINI_API_KEY` all blank the app boots, every page
renders and `composer test` passes: no test is allowed to reach a provider.
`composer test:evals` is the one command that does, it skips itself when no key
is set, and it never blocks.

## Mutation testing

`composer test` reports 100% line coverage. Coverage says every line ran;
mutation says a test actually fails when you break the line. The `mutation`
workflow runs `composer test:mutate` weekly and posts the score to the run
summary. It never blocks a pull request — gating on the score teaches people to
write tests that satisfy the mutator, which is worse than not measuring.

## When a gate fails

Every blocking gate has a way to record an accepted finding. None of them has a
knob you turn down. **Never lower a threshold to make a gate pass** — not
`--exactly=100.0`, not a mutation `--min`. Baseline it with a reason, or fix the
code.

| Gate                      | Failure means                                     | Do this                                                                                                 |
| ------------------------- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| `composer test`           | A test failed, or coverage is not exactly 100%.   | Write the test. Coverage under 100% is missing tests; over is impossible.                               |
| `composer test:a11y`      | axe found a violation on a shipped page.          | Fix the page. A starter kit's a11y defects are inherited by everything built on it.                     |
| `composer test:dead-code` | PHPStan found code nothing reaches.               | Delete it. If it is a framework entry point, add it to `phpstan-deadcode-baseline.neon` with a comment. |
| `composer test:deps`      | A Composer package nothing requires.              | Remove it, or add it to `composer-unused.php` with the reason it is loaded at runtime.                  |
| `composer test:knip`      | An unused frontend file, export or dependency.    | Delete it, or add it to `knip.json`'s `ignore` with a comment.                                          |
| `composer test:js`        | A failing frontend unit test under `resources/js`.| Fix the code or the test; run one file with `bun run test:js <path>`.                                   |
| `composer test:audit`     | A dependency has a known vulnerability.           | Update it. If no fix exists, pin and record it — do not skip the job.                                   |
| gitleaks                  | Something that looks like a credential is staged. | Rotate the key first, then remove it. A rotated key is the only safe fix.                               |

A baseline entry without a reason is the thing this is trying to prevent. Write
why it is there, so the next person can tell an accepted finding from a
forgotten one.

## Commit messages and releases

`composer install` wires up `.githooks/commit-msg`, which rejects a subject that
is not a conventional commit:

```
feat(auth): add passkey sign-in
fix: stop the invite mailer double-sending
docs: document the CI topology
feat(auth)!: drop password login        # breaking change
```

Allowed types: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`,
`build`, `ci`, `chore`, `revert`. The scope is optional. Merge, revert, fixup
and squash subjects pass through untouched. The rejection message prints the
same table, so you do not need this page open.

The prefixes are not decoration — release-please reads them. On every push to
`main` it keeps a release pull request open with the next version number and the
`CHANGELOG.md` entry it generated from the commits since the last tag. Merging
that pull request is how a release is cut: it tags the version, publishes the
GitHub release, and a follow-up job builds the CycloneDX SBOM and attaches
`sbom.json` to it. `feat:` bumps the minor, `fix:` the patch, and a breaking
change bumps the minor while the version is below 1.0.0.

Nothing is released by pushing. If the release pull request is not merged, no
tag exists.

## Checking the machine

`app:doctor` prints one line per check and, for anything that failed, the exact
command that fixes it:

```
  PHP 8.5.0 ............................. PASS
  Coverage driver ....................... FAIL
  ⇂ Coverage driver: composer test:unit and the pre-push hook need one. Load Xdebug in php.ini with xdebug.mode=off; SETUP.md, "First time on a new machine", has the Herd line
```

Exit code is 1 if any check failed, so it drops straight into a script; `--json`
gives the same results as machine-readable output. One check has a side effect
worth knowing about: "Generated TypeScript" regenerates the file and then asks
git whether anything moved, so a stale file is rewritten in place for you and the
fix line tells you to commit it.
