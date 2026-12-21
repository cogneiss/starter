---
type: plan
status: draft
tags: [api-docs, billing, trials, tax, install-prune, docs]
relatedTo: [todo/not-included-followups.status.json, todo/specs/ai-credits-billing.md, todo/specs/b2b-gaps.md, FEATURES.md, wiki/decisions/not-included.md]
---

# Plan: Not-included follow-ups (API docs, trials, tax, billing prune, Not-included split)

The owner approved these items on 2026-12-22; this plan itself waits for approval (wave 0).
Written against `main` at `e8613a7`; the AI-credits interplay was re-verified at `c513068`.
Billing for AI spend is out of scope: another session owns it ("plan grant + top-up
packs"). SSO and Filament stay out; SSO appears only as a recipe.

## 1. Summary

| Id | Goal | Wave | Tier |
| --- | --- | --- | --- |
| A1 | Install `dedoc/scramble`, docs routes behind a gate, Elements renderer under the CSP | 1 | sonnet |
| A2 | Registry-walking document transformer: per-resource paths, schemas, params, errors, auth, idempotency, rate headers; coverage test | 1 (after A1) | sonnet |
| T1 | Trials in the plan catalog: card up front through Checkout, one per organization, trial-ending webhook + notification, billing page state | 3 | sonnet |
| X1 | Stripe Tax behind `BILLING_TAX_ENABLED` (off): automatic tax and tax ID collection at Checkout | 4 | sonnet |
| P1 | Bring the `billing` prune manifest current, add `--no-billing`, define AI + billing apply order, add a fast manifest completeness test | 5 | sonnet |
| P2 | Pruned-tree gate: phpstan, a symbol grep, tsc and a SQLite smoke subset on pruned copies (billing, ai+billing); detached pre-push run | 5 (after P1) | sonnet |
| D1 | Split "Not included" into Non-goals, Recipes, Optional layers; fix FEATURES.md/wiki drift; recipes for on-demand TLS, brokered SSO, tax gaps; parity test | 6 | sonnet |

**Start gate for every merge, and for the start of T1, X1, P1, P2 and D1.** Re-verified at
`c513068` on 2026-12-22: the AI-credits work is in flight on `main`. Its spec is
`todo/specs/ai-credits-billing.md`, its status file `todo/ai-credits-billing.status.json`
(six phases, all `failing`), and two commits have landed (`54ea561`, `c513068`). The working
tree holds its uncommitted edits, among them `FEATURES.md`, `.env.example`, `.ai/rules/billing.md`,
`app/Billing/BillingGateway.php`, `app/Billing/CashierBillingGateway.php`,
`app/Data/BillingSummaryData.php`, `app/Http/Controllers/OrganizationBillingController.php` and
`app/Http/Controllers/StripeWebhookController.php` (`git status --short`, first ten lines read). So:

1. Nothing from this plan merges into `main` while that tree is dirty. A1 and A2 may build in
   their worktrees now; the integrator merges them once `git status --short` is empty.
2. T1, X1, P1, P2 and D1 start when the AI-credits work is merged and its status file is green
   (status phase G1 decides this by command), or when the owner records by hand in the status
   `order_note` that the session is idle and off those files.

What that spec fixes for this plan (read at `c513068`; re-read it at G1, and the merged code wins
over this summary):

- **Plan grant.** `GrantPlanCredits` runs on `invoice.payment_succeeded` for `billing_reason`
  `subscription_create` or `subscription_cycle`. The amount is the plan's `ai_credit_micros` for the
  interval and the reference is the invoice id (`todo/specs/ai-credits-billing.md`, task C). T1
  decides what a trial's first invoice grants (D-T6).
- **Credit packs.** A one-off Checkout through `BillingGateway::paymentCheckoutUrl`, granted on
  `checkout.session.completed` when `mode` is `payment` (task D). X1 covers tax on it.
- **Prune.** That spec does not mention `config/install.php`, and its new files need both layers.
  P1 lists them.
- **Docs.** Its docs task deletes the "Billing for AI spend" row from Not included, so D1 has no
  such row to place.

## 1a. Already done, reused

- Generic API and registry: `routes/api.php:26-40`; `app/Resources/ResourceRegistry.php:37-40,69-72`;
  `app/Resources/ResourceContract.php` (`key`, `label`, `dataClass`, `sortable`, `filters`, `includes`);
  `app/Resources/WritableResource.php:26-43` (`storeRules`, `updateRules`).
- Query dialect: `ResourceQuery::PARAMETERS = ['q','sort','dir','page','per','f','include']`
  (`app/Support/ResourceQuery.php:49`); `per` 1..100 (`app/Http/Controllers/Api/ResourceController.php:32-35`).
- List envelope `ResourceListData` (`rows,total,pages,query,filters,searches`; `app/Data/ResourceListData.php:28-36`).
- Catalogue already walks the registry for keys, abilities, filters, sorts, includes
  (`app/Http/Controllers/Api/CatalogueController.php:22-31`); A2 copies its walk.
- Abilities: `read:<key>` and `write:<key>` (`app/Support/ApiAbilities.php:27-40`).
- Error envelope: `{message}` plus `reference` on 500 (`app/Support/UserFriendlyExceptionRegistrar.php:97-107`);
  `{message, code: plan_feature_unavailable}` 403 (`ResourceWriteController.php:104-108`);
  `{message, errors, code}` 422 on seat limit (`ResourceWriteController.php:136-140`);
  JSON forced for `api/*` (`bootstrap/app.php:105-107`).
- Idempotency: header `Idempotency-Key`, 400 when missing or over 255 chars (`app/Http/Middleware/EnforceIdempotencyKey.php:32-55`).
- Rate tiers: 429 with `Retry-After`, `X-RateLimit-Limit/Remaining/Reset` on every response (`app/Http/Middleware/ApplyRateTier.php:52-53,105-107`).
- Data metadata without Scramble PRO: `DataConfig::getDataClass()` (`vendor/spatie/laravel-data/src/Support/DataConfig.php:60`),
  `DataProperty` with `name`, `type`, `hidden`, `computed` (`vendor/spatie/laravel-data/src/Support/DataProperty.php:12-26`).
- CSP: enforcing by default (`config/security.php:11-18`), added to the `web` group (`bootstrap/app.php:61-62`);
  policy `script-src 'self' 'nonce-…'`, `style-src 'self' 'nonce-…' https://fonts.bunny.net` (`app/Http/Middleware/SetContentSecurityPolicy.php:41-63`).
- Cashier trial support (v16.12.0): `SubscriptionBuilder::trialDays/trialUntil/skipTrial` (`vendor/laravel/cashier/src/SubscriptionBuilder.php:177-205`);
  Checkout passes `subscription_data.trial_end`, clamped to at least now + 48 h + 10 s (`SubscriptionBuilder.php:375-403`);
  `Subscription::valid()` = active or on trial or on grace (`vendor/laravel/cashier/src/Subscription.php:176-178`);
  generic trial reads `organizations.trial_ends_at` (`vendor/laravel/cashier/src/Concerns/ManagesSubscriptions.php:77`);
  webhook stores `trial_end` (`vendor/laravel/cashier/src/Http/Controllers/WebhookController.php:166-176`).
- Cashier tax support: `Cashier::calculateTaxes()` sets the static `$calculatesTaxes` (`vendor/laravel/cashier/src/Cashier.php:213-218`);
  Checkout sends `automatic_tax` and, when taxes or `collectTaxIds()` are on, `tax_id_collection.enabled` (`vendor/laravel/cashier/src/CheckoutBuilder.php:58-74`);
  with tax ID collection Cashier sets `billing_address_collection=required` and `customer_update.name=auto` (`vendor/laravel/cashier/src/Checkout.php:75-81`);
  `collectTaxIds` is copied from the subscription builder (`CheckoutBuilder.php:29-33`); `taxIds()`/`createTaxId()` on the customer (`vendor/laravel/cashier/src/Concerns/ManagesCustomer.php:606,647`).
- Columns already there: `organizations.trial_ends_at` (`database/migrations/2026_12_26_000100_add_billing_columns_to_organizations_table.php:21`),
  `subscriptions.trial_ends_at` (`database/migrations/2026_12_26_000110_create_subscriptions_table.php:27`).
- Prune engine: `app/Support/Install/Pruner.php` plans every layer before applying (`StarterInstallCommand.php:52-56`, applied `:64-66`);
  `billing` layer manifest at `config/install.php:255-374`; prune test `tests/Feature/Console/InstallWizardPruneTest.php:14-49`;
  `checkoutCopy()` (`tests/Pest.php:690-715`).
- Features site parser: sections from `##`/`###` only (`app/Actions/LoadFeatureSections.php:98`); test parser `/^###? (.+)$/` (`tests/Feature/FeaturesPageTest.php:24`).
- On-demand TLS ask endpoint already ships: `/.well-known/starter-domain-check` (`routes/web.php:133`, `wiki/operations/custom-domains.md:50-58`).

## 1b. New dependencies (owner approval required)

| Package | Constraint | Section | Evidence |
| --- | --- | --- | --- |
| `dedoc/scramble` | `^0.13.55` | `require` (D-A1) | v0.13.55 (2026-11-16) requires php ^8.1 and illuminate/contracts ^10-^13 (Packagist metadata, given in the brief; not re-checked this session, no network). Pulled dependencies: not checked; the integrator lists them from `composer require --dry-run` before installing. |

No JS package. No Scramble PRO: Laravel Data support is PRO only (Solo $99, Team $399,
`/tmp/claude-501/scramble/pro.txt`). What PRO would change here: it infers a Data class
returned from a typed controller method. The kit's controllers return `Data` and
`ResourceListData` for every key from one method (`ResourceController.php:28,44`), so PRO
would still see six generic operations with an untyped `Data`. PRO would not produce
per-resource paths. The kit's transformer (A2) is needed either way; PRO saves only the
Data-to-schema mapping, which `DataConfig::getDataClass()` already gives for free.

## 2. Test strategy

- No test reaches the network. Billing tests bind `Tests\Support\FakeBillingGateway`, or install
  `Tests\Support\FakeStripeHttpClient` to assert the exact Checkout request (`.ai/skills/billing/SKILL.md`, "Add a call to Stripe").
- `Cashier::$calculatesTaxes` is static (`Cashier.php:213-218`). Every tax test resets it to `false`
  in `afterEach`, and X1 adds that reset to the shared test setup so no other test inherits it.
- API docs tests generate the document in-process (`php artisan scramble:export --path=<tmp>`
  from a Pest test, or the document route) and assert on JSON. The registry fixture uses the
  `ResourceRegistry` directory override (`ResourceRegistry.php:28-32`) so a test can add a resource
  and see it documented without touching `app/Resources/Definitions`.
- Prune has two guards. The always-on one is P1's manifest completeness test in the default suite:
  on the unpruned tree, every file matching a layer's symbol patterns is under that layer's delete
  list or has an edit entry. It is fast and closes the gap in `InstallWizardManifestTest`, which only
  proves listed paths exist (`tests/Unit/Support/InstallWizardManifestTest.php:7-11`).
- The heavy guard runs on copies (`checkoutCopy`, `tests/Pest.php:690`) in a new `prune` group,
  excluded from the default suite (`phpunit.xml:21` today excludes only `Evals` and `screenshots`).
  It runs through `composer test:prune`, in wave V, and from `.githooks/pre-push` as a detached step
  after a green gate when the pushed range touches `config/install.php` or `app/Support/Install/`.
  There is no CI runner: GitHub Actions is on hold by owner decision and verification is local.
  The existing AI prune case stays in the default suite (group `slow`) as today. Run time: not
  measured; P2 records it in the status note.
- Every deciding command includes the docs gate from `todo/specs/b2b-gaps.md` section 3a:
  `FeaturesCoverageTest`, `FeaturesPathsTest`, `FeaturesPageTest`, `AgentDocPathsTest`,
  `wiki:lint`, `wiki:audit` with zero stale and orphaned. `FeaturesCoverageTest` fails on any new
  route, config file or command that FEATURES.md does not name, so A1 names `config/scramble.php`
  and the docs route names.

DOCS gate string used below (abbreviated `$DOCS` in the spec only; the status JSON spells it out):
`tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php`
and after pest: `php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`.

## 3. Shared-file strategy

Same mechanics as `todo/specs/b2b-gaps.md` section 3: worktree per worker, one Sonnet integrator,
squash merge in phase order, generated files regenerated, never hand-merged.
At most two workers run at once in this plan; every billing task shares files with the next.

### Hotspot ownership

| Shared file | Tasks (wave) |
| --- | --- |
| `app/Providers/AppServiceProvider.php` | A1 (1) gate + Scramble config, A2 (1) transformer registration, X1 (4) `Cashier::calculateTaxes()` |
| `config/billing.php` (u) | T1 `trial_days` per plan, X1 `tax` block; AI-credits session first |
| `app/Billing/BillingGateway.php`, `CashierBillingGateway.php`, `tests/Support/FakeBillingGateway.php` | T1 then X1 |
| `app/Actions/StartBillingCheckout.php` | T1 then X1 |
| `app/Http/Controllers/StripeWebhookController.php`, `app/Listeners/RecordBillingEvent.php` | T1 only |
| `app/Data/BillingSummaryData.php`, `app/Data/BillingPlanData.php`, `resources/js/pages/organization-billing/show.tsx` | T1 only |
| `config/install.php` (u) | T1, X1 append their new files to the `billing` layer; P1 owns the rest |
| `app/Console/Commands/StarterInstallCommand.php`, `tests/Feature/Console/InstallWizardPruneTest.php` | P1 then P2 |
| `phpunit.xml`, `composer.json` (scripts) | A1 (`require`), P2 (`prune` group exclusion, `test:prune`) |
| `.githooks/pre-push`, `.githooks/post-commit` | P2 only (detached prune run, failure warning) |
| `tests/Pest.php` | X1 (`Cashier::$calculatesTaxes` reset) |
| `resources/js/types/generated.d.ts` | T1 regenerates; P1 cuts the billing types in the `billing` layer |
| `lang/{en,nl}/ui.php` (u) | A1 (`api_docs`), T1 (`billing.trial_*`) under own keys |
| `FEATURES.md` (u) | A1/A2 edit only the `/api/v1` paragraph in `## Platform`; the file is union-merged (local `.git/info/attributes`, as in b2b-gaps section 3), so A1/A2 may land before G1. T1/X1 in `### Billing`, P1 in `### Commands`/install text; D1 owns `## Not included` and runs last |
| `wiki/decisions/not-included.md` | D1 only |
| `wiki/operations/ops-read-api.md`, `ops-write-api.md` | A2 |
| `wiki/operations/ops-billing.md`, `wiki/domains/billing-plans.md` | T1 then X1 (separate sections), D1 adds the tax-gaps recipe section |
| `wiki/operations/custom-domains.md`, `wiki/domains/auth-drivers.md` | D1 |
| `.ai/rules/billing.md`, `.ai/skills/billing/SKILL.md` | T1 (trial rule), X1 (tax rule) |
| `.ai/rules/platform-ops.md` | A2 ("a new resource is documented by registration") |

### 3a. Definition of done

As `todo/specs/b2b-gaps.md` 3a: code, docs, screens and FEATURES.md text land together;
each task names its pages under "Done also means".

## 4. Per-task rules every worker loads

`AGENTS.md`, `.ai/rules/index.md` and every matching rule file; `testing-gates` skill;
`billing` skill and `.ai/rules/billing.md` for T1, X1, P1; `platform-ops` skill and rule for A1, A2;
`docs` rule for D1. Standing rules: Stripe only through `BillingGateway`; never log a key,
payload, card data, token or `Idempotency-Key` value; strings in `lang/en` and `lang/nl`;
`#[TypeScript]` Data for Inertia props; `Known limit:` comments for deliberate shortcuts;
`vendor/bin/pint --dirty --format agent` before reporting; `composer test:types` green.
Worker commits use `feat(<scope>)` with `Todo: none`; the integrator commits the status file.

## 5. Schema design

**No task needs a schema change.** Checked:

- Trials: `subscriptions.trial_ends_at` (`2026_12_26_000110_create_subscriptions_table.php:27`) is filled by
  Cashier's webhook (`WebhookController.php:166-176`). The one-trial marker (D-T4) uses the existence of any
  earlier `subscriptions` row, not `trial_ends_at`, because `handleCustomerSubscriptionDeleted` calls
  `skipTrial()` (`WebhookController.php:226-233`) and wipes it. `organizations.trial_ends_at`
  (`..._000100_...:21`) stays unused (generic trials are not chosen).
- Tax: nothing stored locally; addresses and tax IDs live on the Stripe customer.
- API docs, prune, docs: no tables.

If the owner overrides D-T4 to an explicit marker, that is one nullable column
`organizations.trial_started_at timestamp null` (null = never trialed, no index, no FK,
dropped with the row), shown here as text for approval before any migration.

## 6. Waves at a glance

| Wave | Tasks | Parallel | Depends on |
| --- | --- | --- | --- |
| 0 | Owner: approve 1b, defaults in 10, worker count; commit plan files | 0 | none |
| 1 | A1 → A2 | 1 at a time | wave 0 |
| R1 | Top-tier review + attack review (docs gate exposure, try-it token handling) | 1 | A2 |
| 2 | Start gate for billing work (section 1) | 0 | AI-credits merged or confirmed idle |
| 3 | T1 | 1 | wave 2 |
| R3 | Top-tier review + attack review (trial reuse, plan during trial) | 1 | T1 |
| 4 | X1 | 1 | R3 |
| R4 | Top-tier review | 1 | X1 |
| 5 | P1 → P2 | 1 at a time | R4 (P1 must see T1 and X1 files) |
| R5 | Top-tier review | 1 | P2 |
| 6 | D1 | 1 | R5 (FEATURES.md last) |
| V | Final verification (section 9) | 1 + reviewer | D1 |

A1/A2 may build in their worktrees alongside the AI-credits session: they touch no billing file.
They merge only on a clean `main` (section 1), because that session's uncommitted edits include
`FEATURES.md` and `.env.example`, which A1 also edits. D1's
Non-goals and drift fixes could start early, but D1 rewrites the rows T1, X1 and P1 change,
so it runs once.

## 7. Task specs

Common: **Tier** sonnet, effort medium; commit by the integrator; done = the command exits 0. `$DOCS` and `<wiki checks>` are the docs gate from section 2; the status JSON spells them out.
Scramble facts below were read from the v0.13.55 source (`raw.githubusercontent.com/dedoc/scramble/v0.13.55`) by the coordinator.

### A1: Scramble install, gate, renderer under the CSP
- **Depends on:** wave 0 (1b approved). **Wave:** 1. **Rules:** platform-ops, http-routes, ci (composer.json).
- **Owns:** `composer.json`/`composer.lock` (`dedoc/scramble` in `require`), `config/scramble.php` (published; `api_path` `api/v1`;
  `middleware` = `web`, `auth`, `RestrictedDocsAccess`), `app/Providers/AppServiceProvider.php` (gate `viewApiDocs`,
  `Scramble::configure()->expose(ui: '/docs/api', document: '/docs/api.json')`), `resources/views/vendor/scramble/docs.blade.php`
  (published), `config/security.php` (`csp.docs_sources`), `app/Http/Middleware/SetContentSecurityPolicy.php` (docs-route sources),
  `config/api.php` (`docs_enabled`), `tests/Feature/Api/ApiDocsAccessTest.php`, `tests/Browser/ApiDocsTest.php`.
- **What the view does today** (`resources/views/docs.blade.php` in Scramble v0.13.55): lines 9-10 load
  `https://unpkg.com/@stoplight/elements@8.4.2/web-components.min.js` and `.../styles.min.css`, version pinned, no `integrity`
  attribute; inline `<script>` at lines 14, 88 and 96 and an inline `<style>` at line 54. Scramble's `web` middleware puts the page
  under the enforcing CSP (`bootstrap/app.php:61-62`), so as shipped every one of those is blocked.
- **Behaviour:**
  - Publish the view. Add `nonce="{{ Vite::cspNonce() }}"` to each inline `<script>` and `<style>`; add `integrity` (SRI hash of the
    pinned 8.4.2 files) and `crossorigin="anonymous"` to the two unpkg tags.
  - Try the smaller change first: a nonce on the two unpkg tags. A CSP nonce should allow an external script or stylesheet
    element that carries it (CSP behaviour, not checked here; the browser test decides). The docs-only source list below is
    then needed only if a violation remains, for example a file Elements loads at runtime. The worker records which shipped.
  - `security.csp.docs_sources` = `['https://unpkg.com']`; `SetContentSecurityPolicy` appends it to `script-src` and `style-src`
    only when the matched route is the docs UI route. Every other page's policy is byte-identical (tested).
  - Styles Elements injects at runtime: not checked. The browser test loads `/docs/api` and asserts no CSP violation in the console.
    If Elements injects styles, the docs-route list adds the narrowest fix (a hash, else `'unsafe-inline'` for `style-src` on that
    route only), named in `wiki/operations/ops-csp.md`.
  - Scalar is not used: its try-it goes through `proxyUrl` `https://proxy.scalar.com` by default (`installation.txt`, scalar block),
    which would carry a bearer token to a third party.
  - Gate (D-A2): `viewApiDocs` allows any signed-in active user in every environment. `auth` in the middleware list redirects a guest
    to sign-in (a `User`-typed gate alone would give a guest a 403). The docs reveal only what `GET /api/v1/` already shows a token
    holder (`CatalogueController.php:22-31`).
  - `API_DOCS_ENABLED` (default true, `config/api.php` `docs_enabled`) turns both routes off (404).
- **Tests:** guest redirected to sign-in; signed-in user 200 on UI and JSON; `API_DOCS_ENABLED=false` 404; CSP on `/docs/api` holds
  `https://unpkg.com`, on `/dashboard` it does not; the published view's two unpkg tags carry `integrity`; browser test with no CSP
  violation (run outside the sandbox).
- **Command:** `vendor/bin/pest tests/Feature/Api/ApiDocsAccessTest.php tests/Feature/ZeroKeyBootTest.php $DOCS --compact --no-coverage && vendor/bin/pest tests/Browser/ApiDocsTest.php --compact && composer test:deps && <wiki checks>`
- **Done also means:** FEATURES.md `/api/v1` paragraph in `## Platform` (routes, `config/scramble.php`, gate, env key);
  `wiki/operations/ops-read-api.md` section "Generated docs"; `wiki/operations/ops-csp.md` the docs-only source list;
  `wiki/operations/packages.md` row; `.env.example` `API_DOCS_ENABLED=true`.

### A2: Registry-walking document transformer
- **Depends on:** A1. **Wave:** 1. **Rules:** platform-ops, app, resources.
- **Owns:** `app/Support/ApiDocs/ResourceDocument.php` (implements `Dedoc\Scramble\Contracts\DocumentTransformer`,
  `handle(OpenApi $document, OpenApiContext $context)`), `app/Support/ApiDocs/DataSchema.php` (Data class → schema via
  `DataConfig::getDataClass()`), `app/Support/ApiDocs/RuleSchema.php` (rules → request body schema), registration in
  `AppServiceProvider` through `Scramble::configure()->withDocumentTransformers(...)`, `#[ExcludeRouteFromDocs]` on
  `CatalogueController`, `ResourceController`, `ResourceWriteController`, `tests/Feature/Api/ApiDocsCoverageTest.php`,
  `tests/Unit/Support/ApiDocs/DataSchemaTest.php`.
- **Design:** `#[ExcludeRouteFromDocs]` (`src/Attributes/ExcludeRouteFromDocs.php` in v0.13.55) keeps the six generic routes out of
  Scramble's inference. `ResourceDocument::handle` then writes the per-resource document: `Support\Generator\OpenApi` has public
  `$paths`, `paths(array)` and `addPath(Path)`, and public `$components` with `setComponents()`, so the transformer adds paths and
  component schemas directly. (Fallback if that API misbehaves at install: merge the paths into the exported array in a kit
  controller; the worker reports which was used.)
- **Behaviour:**
  - For each `ResourceRegistry::all()` entry: `GET /{key}`, `GET /{key}/{id}`; for a `WritableResource`, also `POST /{key}`,
    `PATCH /{key}/{id}`, `DELETE /{key}/{id}`. Plus `GET /` (catalogue).
  - Schemas: one component per Data class, properties from `DataProperty` (`name` or output-mapped name, type, nullable); `hidden`
    and lazy properties left out; enums as `enum` of backed values. Unknown types become `{}` with a `Known limit:` comment.
  - List response: `ResourceListData` with `rows` typed as the resource component; `filters` and `searches` documented as they come
    back (web-oriented, `ResourceListData.php:34-35`).
  - Query params per resource: `q`, `sort` (enum = `sortable()`), `dir` (`asc|desc`), `page` (min 1), `per` (1-100),
    `f[<filter key>]` per `filters()`, `include` (comma list, enum = `includes()`).
  - Request bodies from `storeRules()`/`updateRules()`. Step one: check whether Scramble's free rule-to-schema converter ("Document
    validation rules" page) can be called on a rules array; if not, `RuleSchema` maps the rule names the kit uses (`required`,
    `string`, `email`, `max`, `in`, `uuid`, `boolean`, `integer`) and documents anything else as untyped.
  - Security: one `http` `bearer` scheme via `$document->secure(...)`. Required ability (`read:<key>` or `write:<key>`) in the operation
    description and an `x-required-ability` extension: OpenAPI bearer has no scopes, and an oauth2 scheme would be false.
  - Writes: required `Idempotency-Key` header parameter (1-255 chars) and its 400 response.
  - Every operation: `X-RateLimit-Limit/Remaining/Reset` response headers; 429 with `Retry-After`; 401; 403 (`code` may be
    `plan_feature_unavailable`); 404 (unknown key or foreign id); 422 with `errors` and optional `code` (`seat_limit_reached`,
    `app/Exceptions/SeatLimitReached.php:15`); 500 with `reference`. One shared `Error` component. 405 is not documented (unrouted).
- **Tests:** the coverage test fails when a registered key has no `/{key}` and `/{key}/{id}` path, a writable key lacks its three write
  operations, or a documented key is not registered; it also registers a fixture resource through the directory override and sees it
  appear. Unit test for `DataSchema` on a fixture Data class. No committed snapshot (D-A1).
- **Command:** `vendor/bin/pest tests/Feature/Api/ApiDocsCoverageTest.php tests/Unit/Support/ApiDocs tests/Feature/Api/ApiDocsAccessTest.php $DOCS --compact --no-coverage && <wiki checks>`
- **Done also means:** `wiki/operations/ops-read-api.md`, `ops-write-api.md` sections; `.ai/rules/platform-ops.md` one line ("a
  registered resource is documented with no extra step; never hand-write a path"); `.ai/skills/platform-ops/SKILL.md` step.

### T1: Trials in the plan catalog
- **Depends on:** start gate (wave 2). **Wave:** 3. **Rules:** billing, app, actions, resources. **Skills:** billing.
- **Owns / shared:** `config/billing.php` (`trial_days` per plan, `null` = no trial; `pro` gets `env('BILLING_PRO_TRIAL_DAYS')`, unset by default),
  `app/Billing/Plan.php` (`public ?int $trialDays`, read in `fromConfig`, `Plan.php:29-50`),
  new `app/Billing/TrialEligibility.php`, `app/Billing/BillingGateway.php` + `CashierBillingGateway.php` + `tests/Support/FakeBillingGateway.php`
  (`checkoutUrl(..., ?int $trialDays)`), `app/Actions/StartBillingCheckout.php`, `app/Http/Controllers/StripeWebhookController.php`
  (`handleCustomerSubscriptionTrialWillEnd`), `app/Listeners/RecordBillingEvent.php` (`AUDITED` gains
  `customer.subscription.trial_will_end`), new `app/Notifications/TrialEndingNotification.php`,
  `app/Data/BillingSummaryData.php` (`onTrial`, `trialEndsAt`), `app/Data/BillingPlanData.php` (`trialDays`, `trialEligible`),
  `resources/js/pages/organization-billing/show.tsx`, `lang/{en,nl}/ui.php` (`billing.trial_*`), `config/install.php` (new files into `billing`),
  `app/Actions/GrantPlanCredits.php` (an AI-credits file; T1 adds the zero-subtotal rule), new `app/Actions/GrantTrialCredits.php`,
  `StripeWebhookController::handleCustomerSubscriptionCreated` (override), `config/billing.php` (`ai_credit_micros.trial` per plan).
- **Behaviour:**
  - Card up front through Checkout (D-T1): `newSubscription(...)->trialDays($days)->checkout(...)`, plus session option
    `subscription_data.trial_settings.end_behavior.missing_payment_method = cancel` (D-T5). Verified by the coordinator on
    docs.stripe.com/payments/checkout/free-trials.md (full-page variant): Checkout collects a payment method by default, and the
    example sends `subscription_data[trial_settings][end_behavior][missing_payment_method]=cancel`. The related subscriptions
    page gives the values `create_invoice` (default), `cancel` and `pause`, so T1 sets `cancel` explicitly. Cashier merges
    session options with `array_merge_recursive` (`vendor/laravel/cashier/src/SubscriptionBuilder.php:414`), so the option sits
    beside the `trial_end` Cashier writes (`:403`).
  - Lengths under 3 days are refused at config load (`PlanCatalog`): Checkout clamps any trial to at least 48 h + 10 s
    (`SubscriptionBuilder.php:383-390`), so 1 or 2 days would not mean what they say.
  - One trial per organization (D-T4): `TrialEligibility::for($organization)` is true only when billing applies
    (`CurrentPlan::billable`, `CurrentPlan.php:42-46`), the plan has `trialDays`, and the organization has no `subscriptions`
    row at all (any status, read inside `OrganizationContext::runAs`). Rows survive cancellation (`markAsCanceled`), and only
    `incomplete_expired` rows are deleted (`WebhookController.php:144-152`), which a trialing subscription never reaches.
    This is eligibility, not plan resolution, so the "plan comes from `CurrentPlan`" rule (`.ai/rules/billing.md`) holds.
    `StartBillingCheckout` passes `trialDays` only when eligible.
  - During a trial nothing else changes: `CurrentPlan` picks the subscription because `valid()` includes `onTrial()`
    (`CurrentPlan.php:52-53`, `Subscription.php:176-178`), so plan features, `api_rate_tier` and seat limits are the paid plan's.
    `ResolveBillingStanding` returns Good for `trialing` (`ResolveBillingStanding.php:24-27,69-71`). `StripeSeatSync` keeps syncing
    quantity (`StripeSeatSync.php:31`); Stripe proration during a trial: not checked; it needs a Stripe test-mode run with the owner's test key (V step 5).
  - AI credits during a trial (D-T6). The AI-credits work grants a plan's full period amount when an invoice with
    `billing_reason` `subscription_create` succeeds (`app/Actions/GrantPlanCredits.php`, called from
    `app/Http/Controllers/StripeWebhookController.php:85-94`). T1 changes two things:
    - `GrantPlanCredits` grants no period amount when the invoice `subtotal` is 0, which is a trial's first invoice. It does
      not test `amount_paid`: a fully discounted invoice, or one paid from customer balance, also has `amount_paid` 0 but a
      `subtotal` above 0, and still earns the grant. Known limit, written as a comment: a plan priced at zero gets no grant.
    - New `app/Actions/GrantTrialCredits.php`, called from a `handleCustomerSubscriptionCreated` override in
      `StripeWebhookController` (parent first, `vendor/laravel/cashier/src/Http/Controllers/WebhookController.php:71`) when the
      payload's `status` is `trialing`. It grants `ai_credit_micros.trial` from the plan (default: the monthly amount times
      `trial_days` / 30, rounded down) through `GrantAiCredits`, with the subscription id as the ledger reference, so a
      replayed event grants nothing.

    The two writes do not depend on event order. Not checked, V step 5 settles each in test mode: that a trial's first
    invoice has `subtotal` 0, whether Stripe sends `invoice.payment_succeeded` for it, and that the first paid invoice after
    a trial carries `subscription_cycle`.
  - Trial ends with a card: Stripe charges, status `active`. Card removed in the portal before the end: Stripe cancels (D-T5),
    `customer.subscription.deleted` marks it canceled, plan falls back to `default_plan`. `paused` is never chosen: Cashier has no
    `paused` handling (`rg -i paused vendor/laravel/cashier/src` is empty) and `Subscription::active()` would count it active
    (`Subscription.php:228-235`), so a paused trial would keep the paid plan.
  - `customer.subscription.trial_will_end` (sent about three days before the end; Stripe behaviour, not checked): routed to the
    organization by `data.object.customer` (`StripeWebhookController.php:94-96`); needs a handler method so Cashier fires
    `WebhookHandled` (`WebhookController.php:48-60`). The handler sends `TrialEndingNotification` (mail) to the owners
    (`Organization::stripeEmail` logic, `Organization.php:56-69`), once per subscription (cache key under `$organization->cacheKey('trial-ending')`, finite TTL 7 days).
  - Billing page: "Trial, ends <date>" badge; plan cards show "N-day trial" only when `trialEligible`.
  - `composer typescript:generate` refreshes `resources/js/types/generated.d.ts` (committed) for the new Data fields.
- **Tests:** `tests/Feature/Billing/TrialTest.php` (eligible first time, not after any earlier subscription row, plan and standing
  during trial, a first invoice with `subtotal` 0 grants no period credits, a fully discounted first invoice still grants them, the trial
  grant is written once and a replay grants nothing, `trialDays` reaches the gateway, the Checkout request body through `FakeStripeHttpClient` carries `trial_end` and
  the end behaviour, short trial refused), `StripeWebhookTest` additions (trial_will_end audited, notified once, signature rules unchanged),
  `BillingPageTest` additions.
- **Command:** `vendor/bin/pest tests/Feature/Billing tests/Unit/Billing tests/Unit/Support/InstallWizardManifestTest.php $DOCS --compact --no-coverage && <wiki checks>`
- **Done also means:** FEATURES.md `### Billing`; `wiki/domains/billing-plans.md` "Trials"; `wiki/operations/ops-billing.md` webhook event list;
  `.ai/rules/billing.md` one rule ("trial eligibility comes from `TrialEligibility`"); `.ai/skills/billing/SKILL.md` "Add a plan" mentions `trial_days`;
  `.env.example` `BILLING_PRO_TRIAL_DAYS=`; the event added to the Stripe dashboard webhook list in ops-billing.

### X1: Stripe Tax behind config, off by default
- **Depends on:** T1 (shares gateway, `StartBillingCheckout`, `config/billing.php`). **Wave:** 4. **Rules:** billing.
- **Owns / shared:** `config/billing.php` `tax` block with the single switch `enabled => env('BILLING_TAX_ENABLED', false)`
  (no separate tax-ID key: `CheckoutBuilder.php:73` turns tax ID collection on whenever `Cashier::$calculatesTaxes` is true, so
  a second key could not turn it off); `app/Providers/AppServiceProvider.php` calls `Cashier::calculateTaxes()` only when
  `billing.tax.enabled`, placed inside the existing billing cut range (`config/install.php:311`, from `Cashier::ignoreRoutes();`
  through `CashierBillingGateway::class);`) or given its own cut; `CashierBillingGateway::checkoutUrl` passes
  `customer_update.address = auto` when tax is on; `tests/Pest.php` resets `Cashier::$calculatesTaxes` (with a `billing` layer cut
  in `config/install.php`); `tests/Feature/Billing/TaxTest.php`; `config/install.php` env key `BILLING_TAX_ENABLED` into `billing`.
- **Behaviour:**
  - Off: Checkout request identical to today (test compares the recorded body).
  - On: Checkout carries `automatic_tax[enabled]=true`, `tax_id_collection[enabled]=true`, `billing_address_collection=required`,
    `customer_update[name]=auto` (from Cashier, `CheckoutBuilder.php:58-74`, `Checkout.php:75-81`) and `customer_update[address]=auto`
    (from the kit). The organization is a Stripe customer before Checkout (`Checkout.php:70-71`), and Stripe calculates tax on the
    address given in the session for an existing customer only "by specifying `customer_update[address]=auto`" (verified by the
    coordinator, docs.stripe.com/tax/checkout/page.md, address table). Cashier sets only `name` (`Checkout.php:80`).
  - Prices need `tax_behavior` set in Stripe (exclusive or inclusive) and a Stripe Tax registration; both are dashboard steps,
    written in ops-billing, not code. How a price without `tax_behavior` behaves: not checked; needs a Stripe test-mode run with the
    owner's test key. The portal's address and tax ID editing is the portal configuration in the Stripe dashboard;
    `billingPortalUrl` passes only the return URL (`CashierBillingGateway.php:28-31`).
  - Nothing stored locally. The billing page shows no tax ID (D-X3).
  - Seat quantity updates: the subscription created by Checkout carries automatic tax at Stripe, so proration invoices are taxed by
    Stripe. Whether Cashier's `updateQuantity` resends `automatic_tax`: not checked; needs the same test-mode run.
  - Credit packs (`BillingGateway::paymentCheckoutUrl`, `todo/specs/ai-credits-billing.md` task D): a one-off Checkout also goes
    through `CheckoutBuilder::create`, so automatic tax applies to it too. X1 sends `customer_update.address=auto` there as well
    and adds one assertion on the pack request body.
- **Command:** `vendor/bin/pest tests/Feature/Billing tests/Feature/ZeroKeyBootTest.php tests/Unit/Support/InstallWizardManifestTest.php $DOCS --compact --no-coverage && <wiki checks>`
- **Done also means:** FEATURES.md `### Billing`; `wiki/operations/ops-billing.md` "Tax" (dashboard steps, what the kit does not do);
  `.ai/rules/billing.md` one rule; `.env.example` `BILLING_TAX_ENABLED=false`.

### P1: Billing prune manifest current, `--no-billing`, layer order
- **Depends on:** X1 (so T1/X1 files are in the manifest). **Wave:** 5. **Rules:** app, billing, ci (composer.json).
- **Premise check.** The brief says the manifest is checked against the source. `InstallWizardManifestTest.php:7-11` only proves
  that each listed path exists and each range start matches once (`Pruner::plan`, `Pruner.php:31-56`). It does not prove that
  nothing outside the list references billing. At `e8613a7` these reference billing and are not in the `billing` layer
  (`rg -l` over app, routes, resources/js, tests, config):
  - `app/Data/OrganizationData.php:7,22,34` (`CurrentPlan`, `billing_enabled`) - fatal on any page that builds it, and it is the
    `dataClass` of `OrganizationResource` (`app/Resources/Definitions/OrganizationResource.php:38`), so the API breaks too.
  - `resources/js/layouts/settings/layout.tsx:15,92-93,137-142` imports `@/routes/organization-billing` (Wayfinder output,
    git-ignored, `.gitignore:7-9`); after the prune that module is not generated, so tsc and Vite fail.
  - `tests/Unit/Billing/PlanCatalogTest.php`, `tests/Support/FakeStripeHttpClient.php`, `tests/Support/StripePayloads.php` (only
    `tests/Feature/Billing` is deleted, `config/install.php:287`).
  - `tests/Feature/AuditLogTest.php:13,83`, `tests/Unit/ArchTest.php:12,25` (imports of deleted classes; `::class` does not
    autoload, so these may pass, but they are dead references; cut them).
  - `resources/js/types/generated.d.ts` (committed, `.gitignore:34`) holds `BillingSummary`, `BillingPlan` and `billing_enabled`.
  - `config/billing.php:79-80` names AI features, and the AI layer does not edit it (cross-layer, below).
- **Owns:** `config/install.php` (`billing` additions above; edits for `OrganizationData` that drop `billing_enabled` and its
  import, layout.tsx cuts of the import, nav item and filter; `lang/{en,nl}/ui.php` `billing` key block cut in both files),
  `app/Console/Commands/StarterInstallCommand.php` (`--no-billing` option, prompt "Keep billing (Stripe)?", default yes;
  `composer remove laravel/cashier` unless `--skip-composer`), the billing-type cuts in `resources/js/types/generated.d.ts`,
  `tests/Feature/Console/InstallWizardCommandTest.php` additions, and new `tests/Unit/Support/InstallManifestCompletenessTest.php`.
- **Manifest completeness test (default suite, fast):** each layer gets a `symbols` list in `config/install.php` (billing:
  `App\Billing`, `Laravel\Cashier`, `CurrentPlan`, `BillingStanding`, `organization-billing`, `StripeWebhookController`, ...;
  ai: `App\Ai`, `App\Mcp`, `Laravel\Ai`, ...). On the unpruned tree, every file under `app`, `bootstrap`, `config`, `routes`,
  `resources/js`, `database`, `tests` that matches a layer's symbols is under that layer's `delete` list or has an `edit` entry
  for it. Docs files are out of scope (D-P4). This is the always-on guard; the copy-based gate (P2) is the heavy one.
- **Layer order (D-P2):** layers apply in the fixed order `ai`, `billing`, `self` (today `array_filter(['ai' => ..., 'self' => true])`,
  `StarterInstallCommand.php:50`). The AI layer gains a cut of the two AI feature lines in `config/billing.php:79-80`; it must run
  before `billing` deletes that file, because `Pruner::plan` runs for every layer on the untouched tree (`:52-56`) and `apply` then
  runs in order (`:64-66`). Files both layers cut (`KnownFeatures.php`, `routes/web.php`, `AppServiceProvider.php`,
  `HandleInertiaRequests.php`, `resources/js/types/global.d.ts`, `config/conventions.php`, `routes/console.php`,
  `resources/js/layouts/settings/layout.tsx`): every range must still match once after the other layer's cuts; P2's both-layers
  case proves it.
- **AI-credits files** (from `todo/specs/ai-credits-billing.md`, tasks C and D; that spec does not touch `config/install.php`).
  They need both layers, so a prune of either one must remove them. P1 re-reads the merged diff and assigns each file:
  - Listed for deletion in both `ai` and `billing`: `app/Actions/GrantPlanCredits.php`, `app/Actions/GrantTrialCredits.php` (T1), `app/Billing/CreditPackCatalog.php`,
    `app/Actions/StartCreditPackCheckout.php`, `app/Http/Requests/StartCreditPackCheckoutRequest.php`,
    `app/Http/Controllers/OrganizationBillingCreditPackController.php`, `tests/Feature/Billing/PlanCreditGrantTest.php` and the
    pack tests. P1 checks what `Pruner::apply` does with a path an earlier layer already removed, and fixes it if it throws.
  - Cut by `ai` from files that survive an AI-only prune: the grant calls in `StripeWebhookController`
    (`handleInvoicePaymentSucceeded`, T1's `handleCustomerSubscriptionCreated` and the two `checkout.session` handlers), the balance and packs in `BillingSummaryData` and
    `OrganizationBillingController`, the credits card in `resources/js/pages/organization-billing/show.tsx`, the
    `organization-billing.credit-pack` route, `ai_credit_micros` and `credit_packs` in `config/billing.php`, the
    `billing.credits.*` strings and the pack env keys. `BillingGateway::paymentCheckoutUrl` has no AI reference and may stay.
  - This gap is live at `c513068` (read, not run). `app/Actions/GrantPlanCredits.php:19` injects `GrantAiCredits`, and
    `app/Http/Controllers/StripeWebhookController.php:7-8,94` imports and calls both. `config/install.php` has no entry for
    them (`rg -n 'GrantPlanCredits|handleInvoicePaymentSucceeded' config/install.php` is empty), while the `ai` layer deletes
    `app/Actions/GrantAiCredits.php`. So `starter:install --no-ai` leaves a webhook that fails on the first paid invoice once
    Stripe keys are set. The existing prune test does not see it: it checks boot and `route:list` only
    (`tests/Feature/Console/InstallWizardPruneTest.php:41-45`). The owner may prefer that the AI-credits session adds its files
    to the `ai` layer itself; P1 then only verifies.
- **Command:** `vendor/bin/pest tests/Unit/Support/InstallWizardManifestTest.php tests/Unit/Support/InstallWizardPrunerTest.php tests/Feature/Console/InstallWizardCommandTest.php tests/Unit/Support/InstallManifestCompletenessTest.php $DOCS --compact --no-coverage && <wiki checks>`
- **Done also means:** FEATURES.md `### Commands` row for `starter:install` options; `wiki/operations/setup.md` or
  `wiki/operations/commands.md` row; README install line if it lists `--no-ai` (not checked).

### P2: Pruned-tree gate
- **Depends on:** P1. **Wave:** 5. **Rules:** tests, ci.
- **Owns:** `tests/Feature/Console/InstallWizardPruneTest.php` (the existing AI case unchanged, group `slow`, still in the default
  suite; new cases `billing` and `ai+billing` plus the phpstan, tsc and smoke steps for all three in group `prune`),
  `phpstan-pruned.neon` (includes `phpstan.neon`, sets `reportUnmatchedIgnoredErrors: false`, used only on a pruned copy because
  `ignoreErrors` entries for deleted files would otherwise fail; the kit's own threshold is unchanged), `phpunit.xml` (`prune` added
  to the excluded groups), `composer.json` script `test:prune` = `pest --group=prune --compact`, `bin/prune-check`,
  `.githooks/pre-push`, `.githooks/post-commit`. `config/install.php` `self` layer: delete `phpstan-pruned.neon` and `bin/prune-check`,
  cut the `test:prune` script and the `prune` group line, since `self` already deletes the prune tests (`config/install.php:375-389`).
- **Per case, on the copy:**
  1. `starter:install --no-ai|--no-billing ... --tenancy=single --skip-composer --no-interaction` succeeds; deleted paths are gone.
  2. Symbol grep: the layer's P1 `symbols` over `app bootstrap config routes resources/js database tests` is empty. Needed because
     `checkoutCopy` symlinks vendor (`tests/Pest.php:710-715`), so Cashier still autoloads and a dangling `use Laravel\Cashier\…`
     would pass phpstan and boot.
  3. `vendor/bin/phpstan analyse -c phpstan-pruned.neon --memory-limit=2G --no-progress` exits 0.
  4. `php artisan route:list --json` succeeds and has no `organization-billing.*` and no `billing.webhook`. With
     `Cashier::ignoreRoutes()` cut and the package still linked under `--skip-composer`, Cashier's own `/stripe/webhook` route may
     reappear; not checked. The worker records what `route:list` shows and asserts that; a real `composer remove` drops it.
  5. `php artisan wayfinder:generate`, `composer typescript:generate`, then `bunx tsc --noEmit`, all exit 0.
  6. Smoke subset on SQLite in memory (`DB_CONNECTION=sqlite DB_DATABASE=:memory:`; the copy inherits `.env`, `tests/Pest.php:703`,
     and must not share the Postgres test database): a frozen list of existing tests for sign-in, dashboard, organization settings and
     the `/api/v1` read API, picked by the worker. Docs tests are not run: D-P4 deletes them in a pruned project.
- **Detached pre-push run.** `.githooks/pre-push` today starts `bin/recheck-todo --detach` after a green `composer verify`
  (`.githooks/pre-push:76-78`); `bin/recheck-todo` detaches with `nohup ... >> "$gitdir/recheck-status.log" &` (`bin/recheck-todo:35-39`)
  and holds a lock in the git directory. P2 follows that pattern: after the recheck line, when
  `git diff --name-only <base> <local_sha> -- config/install.php app/Support/Install` is non-empty for a pushed ref (the hook already
  computes `base`, `:46-47`) and `SKIP_PRUNE_CHECK` is unset, it runs `bin/prune-check --detach`. `bin/prune-check` takes its own lock,
  runs `composer test:prune`, logs to `$GIT_DIR/prune-check.log`, writes `$GIT_DIR/prune-check.failed` (the failing case and log path)
  on red and removes it on green.
- **How a failure reaches the owner:** while `prune-check.failed` exists, `.githooks/post-commit` and `.githooks/pre-push` print one
  line, `prune-check: last pruned-tree run failed, see .git/prune-check.log`, and do not block (`.ai/rules/ci.md`: blocking gates stay
  fast). `php artisan app:doctor` also reports it as one more entry in its `$checks` list (`app/Console/Commands/DoctorCommand.php:59`).
- **Run time:** not measured; P2 records it per case in the status `order_note`.
- **Command:** `vendor/bin/pest tests/Feature/Console/InstallWizardPruneTest.php --compact --no-coverage && vendor/bin/pest tests/Feature/Console/InstallWizardPruneTest.php --group=prune --compact --no-coverage && sh -n .githooks/pre-push && sh -n bin/prune-check && vendor/bin/pest $DOCS --compact --no-coverage`
- **Done also means:** `wiki/operations/testing.md` section "Pruned trees"; `wiki/operations/ci.md` the hook step;
  `.ai/skills/testing-gates/SKILL.md` lists `test:prune` and the warning line.

### D1: Not included in three lists, drift fixed, recipes
- **Depends on:** P2 (all FEATURES.md rows final). **Wave:** 6. **Rules:** docs, general.
- **Shape (D-D1):** `## Not included` keeps one intro paragraph (the site summary is the first block, `LoadFeatureSections.php:145`),
  then three `####` headings: **Non-goals**, **Recipes**, **Optional layers**. Not `###`: a `###` under a `##` removes the `##` section
  itself (`LoadFeatureSections.php:21-22,60-66`) and changes the 24-slug count (`FeaturesPageTest.php:56`) and the "not-included" title
  test (`:108-117`). `####` matches neither `/^(##|###) /` (`LoadFeatureSections.php:98`) nor `/^###? /` (`FeaturesPageTest.php:24`).
  Tables keep their first-column term format, so named-feature extraction keeps working (`FeaturesPageTest.php:36-44`).
- **Rows (D-D2):**
  - Non-goals: Cross-organization invitations, Device fingerprinting, Filament, the four CI rows, the three agent/docs rows, the
    resource-spine rows, AI rows (chat product, images/speech, reranking, provider-hosted vector stores), Scout and a search driver.
  - Recipes (each row links a wiki section): On-demand TLS for custom domains (`wiki/operations/custom-domains.md` "Certificates":
    the ask endpoint already ships at `routes/web.php:133`; the recipe adds a Caddy `on_demand_tls` block and the Forge/Cloud notes),
    Brokered SSO driver (new section in `wiki/domains/auth-drivers.md`: an `AuthDriver` over a broker such as WorkOS, with the two
    fail-open traps from the `AuthDriver` docblock; replaces the "SAML / OIDC drivers" and wiki "SSO and SCIM" rows),
    Tax beyond Stripe Tax (new section in `wiki/operations/ops-billing.md`: tax-exempt customers, reverse-charge invoice wording,
    manual tax rates through Cashier `taxRates`, showing tax IDs in-app), Backups (`wiki/operations/hosting.md`).
  - Optional layers: AI layer (prunable, `--no-ai`), Billing (prunable, `--no-billing`, inert without `STRIPE_SECRET`), Stripe Tax
    (`BILLING_TAX_ENABLED`), Trials (`trial_days`), Row-level security (`DB_RLS`), API docs (`API_DOCS_ENABLED`).
  - "Billing for AI spend" is gone from Not included by then: the AI-credits docs task deletes the row
    (`todo/specs/ai-credits-billing.md`, Docs). D1 names AI credits only inside the AI and Billing optional layers.
- **Recipe text:** before naming files outside the kit (a Caddyfile), the worker reads `wiki/operations/doc-reference-lint.md` and
  writes such names in a form the path lint does not check.
- **Drift fixes:**
  - `wiki/decisions/not-included.md:21-23` claims "the same content". It is not: the wiki has rows FEATURES.md lacks (`:63` SSO/SCIM,
    `:48-49` backup and API docs, `:79` jscpd, `:120-127` nine AI rows, the tooling and database sections) and FEATURES.md has the
    agent/docs table the wiki lacks. Default: FEATURES.md is the canonical list; the wiki is a superset with reasoning. The sentence is
    rewritten to say that, and a parity test enforces one direction.
  - `wiki/...:86` "the `ApiExposable` REST surface" still out → shipped, as FEATURES.md says.
  - `wiki/...:115` chat row aligned with FEATURES.md (saved per-member conversations ship).
  - `wiki/...:48-49` generated API docs leave the list (A1/A2 ship them); backup moves to Recipes.
  - `FEATURES.md:1272` says "`read` and `write:<key>` token abilities"; the code is `read:<key>` (`app/Support/ApiAbilities.php:31`). Fix the text.
  - `FEATURES.md` "On-demand TLS ... certificate issuance does not" understates what ships: the ask endpoint does. Reworded.
- **Owns:** `FEATURES.md` `## Not included`, `wiki/decisions/not-included.md`, the four wiki sections above,
  `tests/Feature/Docs/NotIncludedParityTest.php` (every first-column term in FEATURES.md "Not included" tables appears in the wiki page).
- **Command:** `vendor/bin/pest tests/Feature/Docs/NotIncludedParityTest.php tests/Feature/Docs $DOCS --compact --no-coverage && <wiki checks>`

## 8. Review gates

- One top-tier review (Opus or Fable) per finished green task diff: R1 after A2 covers A1+A2; R3, R4, R5; D1 inside V.
- Attack reviews: R1 (who can reach `/docs/api` and `/docs/api.json`, whether try-it can leak a token off-origin, CSP widened only
  on the docs route); R3 (second trial through cancel/resubscribe, a crafted Checkout return, plan and seats during trial, webhook
  replay of `trial_will_end`).
- Fixes go to a fresh Sonnet worker. The same point failing twice moves to the top tier, and the report says so.

## 9. Final verification wave (V)

1. `COMPOSER_PROCESS_TIMEOUT=0 composer verify` (includes P1's completeness test and the AI prune case).
2. `composer test:prune` (billing, ai+billing, and the heavy steps for ai) and `composer test:sqlite`.
3. `php artisan scramble:export --path=/tmp/openapi.json` then `jq -e '.openapi == "3.1.0" and (.paths | length) > 6' /tmp/openapi.json`.
4. `vendor/bin/pest tests/Browser/ApiDocsTest.php` outside the sandbox: `/docs/api` renders with no CSP violation.
5. Stripe test-mode run with the owner's `sk_test_` key (group `stripe`), by the owner: trial Checkout (end behaviour `cancel`),
   a trial's first invoice (`subtotal` 0, and whether `invoice.payment_succeeded` is sent), the `billing_reason` of the first
   paid invoice after a trial, the trial credit grant written once, proration during a trial, tax Checkout on and off, tax on a
   credit pack, a price without `tax_behavior`, `updateQuantity` with automatic tax.
6. Docs completeness check as `todo/specs/b2b-gaps.md` section 9 step 7.
7. `bin/recheck-status todo/not-included-followups.status.json`, top-tier review of the whole range, then push.

## 10. Defaults taken (owner may override)

API docs
- **D-A1 Runtime, not committed.** Docs are generated at request time (and cached by Scramble), so `dedoc/scramble` goes in `require`.
  A committed `openapi.json` would go stale the moment a project prunes AI (`AiConfirmTokenResource` is in the AI delete list,
  `config/install.php:76`) or registers a resource, and a drift test would then fail in every pruned project. The coverage test
  generates the document and checks it against the registry instead. Affects A1, A2.
- **D-A2 Gate:** any signed-in active user, in every environment; guests redirected to sign-in; `API_DOCS_ENABLED` switches it off.
  Alternative: platform admins only.
- **D-A3 Abilities** shown as text plus `x-required-ability`, not as OAuth scopes.
- **D-A4 Renderer:** Elements from unpkg (pinned 8.4.2, SRI added), `https://unpkg.com` allowed on the docs route only, nonces on the
  published view's inline blocks. Scalar rejected (third-party try-it proxy). Fabric not evaluated. Self-hosting the bundle through bun
  would remove the CDN at the cost of a JS dependency; not chosen.
- **D-A5 Prune:** docs need no prune entry; a pruned resource disappears from the docs by itself.

Trials
- **D-T1 Card up front, Checkout trial.** A Cashier generic trial (`organizations.trial_ends_at`) would need `CurrentPlan` to read a
  second source, because it resolves the plan from subscriptions only (`CurrentPlan.php:48-69`).
- **D-T2 Length** per plan in `config/billing.php` (`trial_days`), off by default, minimum 3 (Checkout clamps to 48 h + 10 s).
- **D-T3 Trial plan** = the plan being bought: full features, seats and API tier.
- **D-T4 One trial per organization** = only when it has never had a `subscriptions` row. No schema. Consequence: an organization that
  once paid without a trial never gets one later. Alternative: `organizations.trial_started_at` (section 5, needs approval).
- **D-T5 `missing_payment_method = cancel`, never `pause`.** Stripe's default is `create_invoice`, so T1 sets it. With a card taken up
  front this is a second guard for a card removed during the trial, not the main path. `pause` is refused because Cashier has no
  paused state and `Subscription::active()` would count it active.
- **D-T6 AI credits during a trial (needs the owner's eye).** A first invoice with `subtotal` 0 grants no period credits (known limit: a plan priced at zero gets none either). The trial
  gets `ai_credit_micros.trial`, by default the monthly amount prorated to the trial length (Pro at 14 days:
  20,000,000 x 14 / 30 = 9,333,333 micros), granted once per subscription. Alternatives: the full period amount (free credit
  for anyone who starts a trial), or 0 (the trial plan's AI features then stop at the zero-balance check, so a trial cannot
  show them).
- **D-T7 Notification:** one mail to owners on `trial_will_end`; no in-app banner beyond the billing page badge.

Tax
- **D-X1** `BILLING_TAX_ENABLED=false` by default; tax ID collection follows it (Cashier ties them, `CheckoutBuilder.php:73`).
- **D-X2** No local storage of address or tax IDs; `customer_update.address=auto` writes the Checkout address to the Stripe customer.
- **D-X3** Billing page shows no tax ID; the portal manages them.

Prune
- **D-P1** `--no-billing` added beside `--no-ai`; interactive default keeps billing.
- **D-P2** Fixed layer order `ai`, `billing`, `self`.
- **D-P3** Two guards. Always on: P1's manifest completeness test in the default suite. Heavy: the `prune` group via
  `composer test:prune`, in V, and detached from pre-push when the push touches `config/install.php` or `app/Support/Install/`, with a
  non-blocking warning on the next commit or push while it is red. No nightly run: GitHub Actions is on hold by owner decision.
- **D-P4 (owner's eye) A pruned project loses the kit's docs tests.** Neither layer edits `FEATURES.md`, the wiki or `.ai/`
  (`rg -n 'FEATURES|wiki/|\.ai/' config/install.php` finds nothing), so a project pruned with `--no-ai` today keeps docs that cite
  deleted paths, and `FeaturesPathsTest` and `AgentDocPathsTest` would fail there on day one (inferred, not run). Default: the `self`
  layer deletes `FeaturesPathsTest`, `FeaturesCoverageTest`, `FeaturesPageTest`, `AgentDocPathsTest` and `tests/Feature/Docs`, and
  keeps `FEATURES.md` as the kit's record. This changes what every new project inherits: it starts without docs gates. Alternative:
  each layer cuts its own FEATURES.md, wiki and `.ai/` text, which keeps the gates but roughly doubles the manifest and must be kept
  current with every docs edit. Owned by P1 (manifest) and checked by P2 step 6.

Docs
- **D-D1** `####` sub-headings inside `## Not included`; 24 slugs and 5 groups unchanged.
- **D-D2** Row placement as in D1; FEATURES.md canonical, wiki a superset, one-way parity test.
- **D-D3** Recipes live as sections in existing pages (`wiki/operations/custom-domains.md`, `wiki/domains/auth-drivers.md`,
  `wiki/operations/ops-billing.md`, `wiki/operations/hosting.md`), no new directory.

Open questions that block a design: D-T6 only, and only for T1's grant line. D-P4 needs a yes before P1.

## 11. Estimates

- **Workers:** 7 Sonnet build workers (A1, A2, T1, X1, P1, P2, D1), 1 Sonnet integrator per wave (about 5), 4 top-tier reviews
  (Opus or Fable) plus 1 final. About 17 sessions, over 6 in total, so it needs the owner's yes. Concurrency never above 2.
- **Wall clock:** A1+A2+R1 about 4 h and can run now. T1 through D1 about 9-11 h after the start gate, mostly serial.
- **Cost (rough, not measured):** builds $5-12 × 7 = $35-85; integrators $15-30; reviews $40-80. About **$90-195**.
- **Basis:** per-session ranges reused from `todo/specs/b2b-gaps.md` section 11 (same kit, same tiers), scaled by task count; no
  measured spend from that run was read.
- **Biggest risks:**
  1. Runtime-injected Elements styles under the CSP (not checked; A1's browser test decides).
  2. Stripe behaviour still unverified: `tax_behavior` on prices, proration during a trial, `updateQuantity` with automatic tax. Each
     needs a test-mode run with the owner's test key (V step 5).
  3. Merge friction with the AI-credits work on `config/billing.php`, the gateway, the webhook controller and `config/install.php`.
  4. Pruned-tree gate run time is unmeasured; three copies with phpstan and tsc may take several minutes each.
