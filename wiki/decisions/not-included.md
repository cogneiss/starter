---
title: Not included
status: current
supersedes: []
code_refs:
    - FEATURES.md
    - todo/specs/theming-system.md
    - app/Support/ResourceQuery.php
    - app/Ai/ConfirmableActions.php
    - app/Ai/Middleware/RecordAudit.php
    - .ai/rules/database.md
    - config/database.php
    - tests/Unit/Conventions/SchemaConventionTest.php
    - app/Concerns/LowercasesEmail.php
    - database/migrations/0001_01_01_000000_create_users_table.php
    - tests/Feature/Docs/NotIncludedParityTest.php
    - config/scramble.php
    - app/Support/ApiDocs/ResourceDocument.php
    - app/Support/ApiDocs/ResourceOperations.php
    - app/Support/ApiDocs/OperationResponses.php
    - app/Support/ApiDocs/OperationParameters.php
    - config/api.php
    - config/billing.php
    - config/install.php
    - composer.json
    - routes/web.php
    - app/Support/ApiAbilities.php
    - app/Ai/Agents/Assistant.php
    - resources/js/lib/motion.ts
    - tests/Feature/PrecognitionParityTest.php
updated: 2026-12-26
---

# Not included

Absent on purpose, so a gap can be told from a decision. `FEATURES.md` carries the
canonical list. This page carries every one of its terms, adds the reasoning, and
has extra rows of its own. `tests/Feature/Docs/NotIncludedParityTest.php` fails
when a term there is missing here. The three groups below match its three lists:
non-goals, recipes and optional layers.

## Product surfaces

Billing, a write API and a media library used to sit on this list and have
shipped, each in a narrow form. Billing is Stripe through Cashier with a plan
catalog and seat limits, off until a key is set ([[operations/ops-billing]],
[[domains/billing-plans]]). It now also meters AI spend: a paid plan grants AI credit
each period and one-off packs are sold through Checkout, so "Billing for AI spend"
left the AI-layer table below (`FEATURES.md`, [[operations/ops-billing]]). The write API covers organization invitations only,
so every other resource at `/api/v1` is still read-only ([[operations/ops-write-api]]).
The media library takes files only through the scan path, and its first consumer
is member avatars ([[domains/media-library]]). The admin panel and the token-auth
read API left earlier, with the platform ops layer ([[operations/ops-admin-area]],
[[operations/ops-read-api]], [[operations/ops-api-tokens]]).

A public pricing page, Microsoft (Entra ID) sign-in and a cookie consent banner
ship too (`routes/web.php`, `composer.json`,
[[domains/billing-plans]], [[features/authentication]],
[[operations/ops-analytics]]). Each is narrow. The pricing page reads its amounts
from config and not from Stripe. There is no SAML or OIDC flow. Consent is one
yes or no with no categories, and existing accounts are not asked to accept a
new version of the terms.

Two entries left this list with the UX layer. Localization shipped, one server
side set of translation files, a supported-locale list and a key parity test
([[domains/ux-i18n]]). So did the upload surface, though not as a general file
manager: uploads exist to feed a bulk import, are quarantined until a scanner
returns clean, and expire if nobody promotes them ([[domains/ux-import-and-uploads]]).
The media library that followed builds on that scan path.

Announcements are in, as banners rather than a messaging product: scheduled,
per-organization or global, dismissed for good per member, and written from the
admin area (`FEATURES.md`, [[operations/ops-admin-area]]).

Generated API docs left this list too: they are served at `/docs/api`
(`config/scramble.php`, `app/Support/ApiDocs/ResourceDocument.php`,
`app/Support/ApiDocs/ResourceOperations.php`,
`app/Support/ApiDocs/OperationParameters.php`,
`app/Support/ApiDocs/OperationResponses.php`), with
`API_DOCS_ENABLED` to switch them off (`config/api.php`). Backups were once listed
as an optional module for regulated surfaces. The kit still ships no backup job,
and they are now a recipe below.

## Non-goals

Decided against, with the reason.

### Tenancy, access and admin

| Skipped                                     | Why                                                                                          |
| ------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Cross-organization invitations              | Marketplace-shaped rather than universal; email-domain join and access requests shipped ([[domains/organization-domain-join]]) |
| Device fingerprinting                       | Privacy-hostile, and in practice serves marketing attribution rather than authentication     |
| Per-person activity tracking                | It needs a log of every page a person opens. Token risk ratings read the API request log, which holds no person ([[operations/ops-usage-and-limits]]) |
| Filament                                    | The admin area already serves platform operations on the same Inertia stack ([[operations/ops-admin-area]]); a second UI framework would double the component layer to maintain |
| SCIM                                        | Provisioning stays out. Brokered sign-in is a recipe below |

Postgres row-level security was on this list and is now built as an optional,
off-by-default second layer behind the query-level scopes
([[operations/ops-row-level-security]]). The scopes still fail closed on their own.

See [[decisions/org-access]] and [[features/authentication]].

### CI

| Skipped                          | Why                                                                            |
| -------------------------------- | ------------------------------------------------------------------------------ |
| Test sharding across runners     | The suite runs in parallel in a couple of minutes                              |
| Lighthouse scores                | Scores swing with the runner, so the gate would flake and get ignored. Byte and query counts do not swing, so `bin/bundle-budget` and `tests/Feature/ListQueryBudgetTest.php` budget those |
| `composer-require-checker`       | Overlaps `composer-unused` and is noisy against a runtime-resolving framework  |
| envy (`.env` drift)              | `.env.example` and `app:doctor` cover it; the check fires on unrelated changes |
| Dropping `jscpd`                 | Stays as the duplicate-code gate; its overlap with the other gates was not measured |

See [[decisions/ci-quality]].

### Agent and documentation

| Skipped                                         | Why |
| ----------------------------------------------- | --- |
| A `setup` script in `bin`, Sail, a devcontainer | A third way to start the app would have to be kept in step with the other two. `composer setup` handles a fresh clone (`composer.json`) |
| A Scout-indexed, searchable wiki                | Forces the search-driver decision the resource spine does not make, for a few dozen files that `rg` reads in milliseconds |
| A language model anywhere in the pipeline       | `/document` runs on a developer's machine. In CI it means an API key in the build, a cost on every push and a gate that is not deterministic |

See [[operations/documentation]].

### Interface, mail and reports

Each of these was weighed during the interface, import and export round and left
out. The specs behind them name the screen or file that would be the first
consumer, and none exists.

| Skipped | Why |
| ------- | --- |
| Tabs | No screen has alternative views of one thing. Settings navigates by route, and tabs on a settings form would hide unsaved fields and errors. Add them with `bunx shadcn add tabs` when a screen needs them. |
| Kanban board | No model has stages people move records between. Invitation, membership and export statuses change through actions with rules, not by dragging. |
| Virtual list | Lists are paginated on the server. The one unbounded list, import failures, is capped. |
| Resizable panels | No screen has two panes that trade width. The detail drawer is an overlay and table columns have their own resizer. |
| Rich text editor | No text a person writes is stored and rendered as HTML. Announcements take inline Markdown instead, rendered by `RenderInlineMarkdown`. |
| Model state machine package | No model has four or more states with branches or a way back, and a state-class cast would be a second pattern next to string columns cast to backed enums. |
| Tags | No model has tags and no screen would edit them. |
| Pixel-diff gate | A blocking screenshot test would flake across macOS and Linux text rendering. `screenshots.yml` retakes the stable pages weekly and opens a pull request instead. |
| Horizon | It works only with Redis queues. The kit runs on the database queue, and `/health` and `app:doctor` already check that a worker runs. |
| Per-organization mail | Declined by the owner. Mail is sent from one platform configuration. |
| Support tickets | Declined by the owner. A help desk is a product surface of its own; use a hosted one. |
| `react-colorful` | The brand colour field uses the native colour input, which brings a picker, keyboard support and an eyedropper without a package. |
| `maatwebsite/excel` | It builds the whole workbook in memory. `openspout/openspout` streams rows, which the import and export promise. |
| Chromium PDF | It needs Node and Chromium on every server. The revenue PDF uses the pure-PHP dompdf driver, so it has tables and no charts. |

The two rows marked as declined were put to the owner, who said no. Revisit tabs,
kanban, virtual lists and resizable panels when a screen has a real use for one,
and revisit the state machine package when a model reaches four states with branches
(`wiki/operations/packages.md` lists what is installed instead).

### The resource spine

Cut back because the pattern pays off with several consumers reading one adapter.
The shape is [[architecture/six-method-spine]] and [[decisions/resource-spine]].

| Skipped                                              | Why |
| ---------------------------------------------------- | --- |
| Scout and a search driver                            | Scout forces a driver decision a starter should not make; the shipped search is driver-free (`app/Support/ResourceQuery.php`) |
| `visibleTo()` / `scopeFilter()` / `find()`           | Policies already answer what a member may see, and an adapter copy is a second place to get it wrong |
| `actions()` / `actionSchemas()`                      | Writes an agent may propose are listed by hand in `app/Ai/ConfirmableActions.php` |
| `ApiExposable` / `ApiWritable` contracts             | The REST surface shipped through `ResourceContract` and `WritableResource`, with `read:<key>` and `write:<key>` abilities (`app/Support/ApiAbilities.php`); a second pair of contracts, a wider ability catalog and writes for every resource stayed out |
| Resource loom (spec generator, archetypes, codemods) | It assumes a tenant kit, a resource kit and a branding kit underneath |
| AI presentation manifest and drafter                 | Only meaningful once the loom generator is in |
| Cheatsheet parity CI                                 | Machinery for a package that is not here |
| Motion layer (`useLoomMotion`, `<CountUp>`)          | The package version stayed out; `resources/js/lib/motion.ts` is the token module the components read |
| Guard G6 (precognition on form routes)               | Shipped as a test rather than a convention guard, `tests/Feature/PrecognitionParityTest.php` |

The UX layer supplied the consumers the cut was waiting for, so some of what was
cut has since shipped in another form:

| Was skipped                                   | What shipped instead                                                                                                                                                  |
| --------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `searchQuery()` / Scout / a generic `/search` | A scoped `search` endpoint over the registry, a word-prefix match through `ResourceQuery` (full-text on Postgres, `like` elsewhere) and still driver-free, the Scout decision is deferred, not made ([[domains/ux-search-and-palette]]) |
| ⌘K palette                                    | The client half of that endpoint, keyboard-first ([[domains/ux-search-and-palette]])                                                                                  |
| `visibleTo()` / `scopeFilter()` / `find()`    | Not resurrected as adapter methods. The list kit filters at the query level and lets the policy answer the rest ([[domains/ux-list-kit]])                             |
| The motion layer                              | A token module the components read, honouring `prefers-reduced-motion` ([[domains/ux-motion-and-a11y]])                                                               |
| Guard G6 (precognition on form routes)        | `tests/Feature/PrecognitionParityTest.php`, walking the router rather than the filesystem ([[domains/ux-forms-precognition]])                                         |

The third row is the one worth reading twice. The original reason for cutting
`visibleTo()`, _policies already answer that question, and duplicating the rule
in an adapter is two places to get it wrong_, held, so search and lists got a
scope at the query level and a policy check on top, and no third copy of the
rule in an adapter method.

### The AI layer

Shipped as a layer, not a product. This is the reasoning for what was left out:

| Skipped                                              | Why                                                                                                         |
| ---------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| A full chat product                                  | The assistant ships saved per-member conversations (`app/Ai/Agents/Assistant.php`). Sharing, moderation and a team inbox are a product; blocks, tools and confirm tokens are its foundation |
| Images, speech, transcription, provider file storage | Supported by the SDK, but each brings storage, moderation and a second provider account                     |
| Reranking                                            | Pays off against a tuned corpus, and there is no corpus here to tune                                        |
| Provider-hosted vector stores                        | pgvector keeps the corpus inside the tenancy boundary the rest of the kit enforces                          |
| `Approvable` from laravel/ai                         | The propose-then-confirm token also covers MCP and needs no `Conversational` agent; `app/Ai/ConfirmableActions.php` |
| OpenTelemetry gen_ai exporter                        | Still in Development status upstream; Sentry already emits gen_ai spans ([[operations/ops-error-reporting]]) |
| Contextual retrieval                                 | Only vendor evidence for it; would be an opt-in flag |
| MCP spec 2026-07-28 features                         | laravel/mcp serves the version but still advertises dynamic client registration; the stdio entry and the token-authenticated remote endpoint ([[domains/ai-mcp-server]]) are enough for now |
| A prompt-injection classifier                        | No production path; deterministic controls (fencing, read-only tools, confirm tokens) stay instead |
| Durable workflows (`durable-workflow/workflow`)      | Queue plus Reverb already covers long runs; maturity was not the reason |
| Provider-hosted agents                               | Beta and not zero-data-retention eligible, so tenant data would leave the boundary |
| A2A, ACP, AP2, x402, WebMCP                          | No current need; watch only |

The vector store row is the one with teeth. Every other control in the layer assumes the
data never leaves a database this application scopes, see
[[domains/ai-retrieval]] and [[architecture/fail-closed-scoping]]. A hosted store
puts the corpus somewhere `BelongsToOrganization` cannot reach, so the boundary
would have to be re-implemented against someone else's filter API.

An earlier cut in the resource spine, `actions()` / `actionSchemas()`, was only
useful to an AI assistant layer. That layer shipped, so the cut is now half
answered: `app/Ai/ConfirmableActions.php` is the registry of writes an agent may
propose ([[domains/ai-confirm-tokens]]). It is explicit rather than derived from
an adapter, because a write an agent can reach is worth listing by hand.

### Developer tooling

Three language-level code graphs (graphify, code-review-graph and gitnexus) were
rebuilt after every commit until 2026-10-29. They were dropped for lack of
evidence that they made agents more accurate here; `FEATURES.md` now lists
Laravel Brain as the only code graph ([[architecture/graph-before-grep]]).

Also absent. The `@laravel/stream-react` plus Streamdown chat client waits on a
spike, since it is pre-1.0 and has no confirmed Inertia 3 fit. Chisel is
pre-1.0 and only strips optional modules for forks. Inertia DevTools is not in
the 3.11 release notes and Live Props has no screen that needs it. Instant
visits have no call site yet; adopt them on the first page that ships a
loading skeleton. Promptfoo, Braintrust and a Node
sidecar are not part of the kit: the Pest evals plugin and `laravel/ai` cover
what they would add.

### Database design

Four things a schema review might expect are absent. `.ai/rules/database.md`
states each one as a rule.

No `timestampTz` column. A probe on PostgreSQL saved the same instants into a
plain `timestamp` column and a `timestampTz` column through Eloquent. With the
session pinned to UTC, both columns returned the same instant for a Carbon in
UTC. With the session left at the server default, `Asia/Kolkata` on the machine
that ran the probe, the `timestampTz` column came back 5 hours 30 minutes off
and a `useCurrent()` default on the plain column was 19,800 seconds off. So the
pin is what keeps a time correct, and `config/database.php` sets it on the
PostgreSQL, MySQL and MariaDB connections. The MySQL value is the offset
`+00:00`, because a named zone needs time zone tables that a server may not
have loaded. The type also means something on PostgreSQL only: the MySQL and
SQLite grammars build a plain timestamp for it. A Carbon in another zone lost
its instant on both column types, pinned or not, because Eloquent saves the
wall-clock time and drops the zone. The rule answers that with `->utc()`.
Nothing here runs MariaDB, so its pin is untested.

No check constraint on a value set. A status is a string column with an enum
cast, since a new value would otherwise need a constraint migration on every
engine. A check constraint is allowed for a rule that can never change. The
kit's schema has one such rule, on `email`, described below. PostgreSQL and
MySQL accepted a constraint added with `alter table` and refused a bad row.
SQLite refused the statement, so SQLite goes without.

No partial unique index that frees a soft-deleted value. A deleted
organization keeps its slug, so a unique index on a soft-deleting table stays
plain, and `tests/Unit/Conventions/SchemaConventionTest.php` fails on a
`Rule::unique` that skips deleted rows. A partial unique index is still the
tool for a rule that binds only some rows, such as one pending invitation per
email and organization.

No engine feature folds the case of an email address. PostgreSQL and SQLite
compare text by case and MySQL's default collation does not, so an address
stored as typed is two rows on two engines and a unique violation on the
third. The kit stores the address in lower case instead.
`app/Concerns/LowercasesEmail.php` lower-cases `email` on every Eloquent write
to the models that have the column, a case in the convention test fails for a
model that leaves the trait out, and each lookup lower-cases what it was given
before it queries ([[features/authentication]]). Each alternative lost for its
own reason. A `citext` column exists on PostgreSQL only. A
functional unique index on `lower(email)` stops two rows that differ by case,
but the stored value stays mixed, so every lookup must wrap the column in
`lower()` and one that forgets finds nothing. A collation change is a
different statement on each engine, and SQLite's `NOCASE` folds ASCII letters
only.

A query builder write goes past the trait, so a check constraint named
`<table>_email_lowercase` backs it on PostgreSQL and MySQL. The migration that
creates the table adds it, and
`database/migrations/0001_01_01_000000_create_users_table.php` is the pattern.
The constraint refuses an ASCII capital. It is not `email = lower(email)`,
because MySQL's default collation makes that comparison true for every value.
MySQL gets `not regexp_like(email, '[A-Z]', 'c')` and PostgreSQL gets
`email !~ '[A-Z]'`. SQLite cannot add a constraint to an existing table and
has none. `tests/Unit/Conventions/SchemaConventionTest.php` writes a capital
past the model to each table on PostgreSQL, and fails for a table that has the
column and no constraint. No standing test proves that MySQL refuses a
capital. A database migrated before the constraint existed has none until it
is rebuilt. `select count(*) from users where email <> lower(email)` counts
the rows there that still hold a capital, and on PostgreSQL and SQLite such a
row stops matching a sign-in until it is lower-cased.

## Recipes

Not in the kit, but the wiki has a written path to add each one.

| Recipe | Where | Why it is a recipe |
| ------ | ----- | ------------------ |
| On-demand TLS for custom domains | [[operations/custom-domains]], "Certificates" | The host resolver and the ask endpoint ship (`routes/web.php`); issuing certificates depends on the deploy target |
| Brokered SSO driver              | [[domains/auth-drivers]], "Brokered SSO driver" ([[features/authentication]]) | SAML and OIDC bring heavy dependencies and per-provider debugging, and a broker is priced per connection |
| Tax beyond Stripe Tax            | [[operations/ops-billing]], "Tax beyond Stripe Tax" | Exemptions, invoice wording and manual rates depend on where a product sells |
| Backups                          | [[operations/hosting]], "Backups" | The tool and the retention depend on the host |

## Optional layers

Ships in the kit, and can be switched off or removed at install.

| Layer              | Switch | Notes |
| ------------------ | ------ | ----- |
| AI layer           | `--no-ai` | Removed by `starter:install` (`config/install.php`) |
| Billing            | `--no-billing` | Removed by `starter:install`; inert until `STRIPE_SECRET` is set (`config/billing.php`) |
| Stripe Tax         | `BILLING_TAX_ENABLED` | Off by default ([[operations/ops-billing]]) |
| Trials             | `trial_days` | Per plan in `config/billing.php` ([[domains/billing-plans]]) |
| Row-level security | `DB_RLS` | Off by default ([[operations/ops-row-level-security]]) |
| API docs           | `API_DOCS_ENABLED` | On by default (`config/api.php`) |

## Drafted, not shipped

`todo/specs/theming-system.md` is a design note for a theming system. It is a
spec, not code.
