---
type: plan
status: draft
tags: [b2b, billing, tenancy, api, adoption]
relatedTo: [todo/b2b-gaps.status.json, todo/specs/adonis-adoption.md, FEATURES.md]
---

# Plan: close the B2B gaps (billing, seats, domains, write API, roles, media, custom domains, host classifier)

## 1. Summary

The owner approved eight items on 2026-12-21 (SSO and Filament are out). They
become **17 build tasks**: one small serial task (B00) in Wave 0b beside the
integrator's dependency install, then **3 build waves** (6, 6 and 4 workers),
and one **final verification wave (V)**. Docs, frontend and features are
part of each task's definition of done (section 3a), not a later wave. Every
build task goes to a Sonnet worker in its own git worktree with its own
Postgres databases. One integrator folds each finished branch into `main` in a
fixed order. Opus does the planning (this file), one review per wave, and the
attack reviews.

| Item | Tasks |
| --- | --- |
| (all organization-owned tables) | B00 RLS `protectTable` helper |
| 1 Billing (Cashier, organization is the billable) | B01 package schema, B08 billing core + webhook, B09 billing settings page, B15 grace/past-due gate |
| 2 Plans + seat limits (config catalog, Cashier quantity, Pennant) | B06 plan catalog + Pennant plan layer, B04 member chokepoint, B14 seat limits + quantity sync, B16 plan gates |
| 3 Email-domain join / access requests | B03 shared domain verification, B11 domain join + access requests |
| 4 Write API + idempotency (`include` on `ResourceQuery`, no query-builder package) | B07 idempotency keys, B12 write API on invitations |
| 5 Self-serve role builder | B05 |
| 6 Media library through the scan path | B01 (media table), B13 |
| 7 Custom domains (own resolver, no package) | B03 shared domain verification, B10 domain resolver |
| 8 Host classifier | B02 |

**Start gate.** Execution begins only after Orca session
`c2c78494-376b-4199-81cc-41be0e4cc32e` has finished, committed and pushed.
The integrator runs these **outside the sandbox** (inside it, `orca` gets
`runtime_access_denied`/EPERM, seen 2026-12-21) and starts Wave 0b only when
every line holds:

```bash
cd /Users/hardik/Code/Cogneiss/starter
test -z "$(git status --short)"                                   # clean tree
git fetch origin && test -z "$(git log origin/main..main --oneline)"   # nothing unpushed
for state in working blocked waiting; do                         # session idle
  orca agent list --state "$state" --json | rg -q 'c2c78494-376b-4199-81cc-41be0e4cc32e' && { echo "session still $state"; exit 1; }
done
orca agent show orca_session_id:c2c78494-376b-4199-81cc-41be0e4cc32e --json   # read: state done, or no open pane
bin/recheck-status todo/adonis-adoption.status.json && test -z "$(rg -l '"failing"' todo/adonis-adoption.status.json)"
```

The `--json` field names of `orca agent show` are not checked; the loop above
decides idleness by `--state` alone, which `orca agent list --help` documents
(working, blocked, waiting, done). Stale agent worktrees: 27 exist under
`.claude/worktrees` (`git worktree list`, two locked at `3eb0a59`); any with
unmerged commits touching a section 3 hotspot (`git log main..<branch> --stat`)
is raised with the owner, never removed silently.

The earlier brief's "adonis still in flight" premise looked stale on
2026-12-21 (`git status --short` empty, `PurgeOrganizationExportFiles.php`
tracked, 21/21 adonis phases `passing`); the gate above replaces it.

Nothing is built until Wave 0 closes. Wave 0 is owner work:

1. Approve the schema design in section 5 with one yes.
2. Approve the two new composer dependencies (section 1b).
3. Confirm or override the defaults taken in section 10.
4. Approve the worker count (section 11). It is over 6 in total.
5. Commit this file and `todo/b2b-gaps.status.json`, or no worktree has the spec.

## 1a. Already done — reused

Re-checked against `main` at `01825f0` on 2026-12-21 (after `594fc19` invite-token registration, `020b66f` export of memberships and roles, `01825f0`, `27f2dce` memberships outside RLS); line numbers below are at that commit. A task builds only what this
table does not name.

| Task | Already on `main` (file:line) | Reused instead of built |
| --- | --- | --- |
| B02, B10 | `App\Auth\Contracts\OrganizationResolver`; `SessionOrganizationResolver`, `SubdomainOrganizationResolver`, `SingleOrganizationResolver` (`app/Auth/Resolvers/*`); the map in `app/Providers/AppServiceProvider.php:62-67` bound at `:82-85`; `config/organizations.php` key `resolver` ("session", "subdomain", "single"); `ResolveOrganization` middleware (`app/Http/Middleware/ResolveOrganization.php:21,30`) | The domain resolver is a fourth class in the same map. The apex/organization host check moves out of `SubdomainOrganizationResolver.php:22-27` into the classifier; the reserved-label guard (`:31`, `ReservedSlugs`) stays. |
| B03, B10, B11 | `App\Webhooks\ResolvesHostnames` contract plus `NativeHostnameResolver` (bound `AppServiceProvider.php:83`) as the testable-DNS pattern | The TXT lookup is a **new** sibling contract in the same style. `ResolvesHostnames` returns IPs only (`ResolvesHostnames.php:20`) and `rg dns_get_record app` has no hits, so nothing does TXT today. |
| B04, B11, B14 | `AcceptOrganizationInvitation` (membership `firstOrCreate` + role assign, `:39-65`), `ReactivateOrganizationMembership`, `CreateOrganization` (owner membership under `RowSecurity::bypass`, `:40`), `CreateOrganizationInvitation`, `OrganizationInvitationImport::handle` (`app/Imports/OrganizationInvitationImport.php:65`) | B04 extracts the attach step into one action and every join path calls it; the seat check lives there once. Invitations stay the join token. |
| B04, B14 | Removal sites: `RemoveOrganizationMembership.php:23-44`, `LeaveOrganization.php:24`, `SuspendOrganizationMembership.php:18-23`, `ReactivateOrganizationMembership.php:12-15`, bulk goes through the per-member actions (`OrganizationMemberBulkController.php:68-70`), so it needs no edit; `DeleteAccount.php:28-105` (restructured in `27f2dce`) keeps memberships but anonymises and deactivates the user (`is_active => false`) and soft-deletes it, writing through `DB::table` and `forceFill`, so no membership event fires; organization ids are collected at `:84`, `DeleteUser.php:19-24`, `ArchiveOrganization.php:21-42`, `PurgeArchivedOrganizationsCommand.php:37` | Each site dispatches one idempotent recount job after commit. No observer, because `DeleteAccount` changes seats without touching a membership row. Seat counts exclude memberships of inactive or soft-deleted users. `RestoreOrganization.php:11-13` needs the billing counterpart of archive (B08). |
| B04, B11 | `AssertRegistrationAllowed::handle` (`app/Actions/AssertRegistrationAllowed.php:44-59`: open; invite_only needs the invitation token or a provider-verified address with a pending invitation; waitlist needs an approved entry plus the signed link or a verified provider, and never admits on an invitation, `:38`. The coordinator's note that waitlist mode now admits pending invitees is **not** on `main` at `01825f0`: `:38` and `:52-55` still refuse it, and `SignupModeTest.php:222` asserts that. If it lands, B04's and B14's waitlist cases flip and their specs are re-read); `CreateUser::handle` runs it first (`app/Actions/CreateUser.php:29-34`) and accepts the token's invitation (`:45-48`); `SignupModeTest` (`tests/Feature/SignupModeTest.php:103-345`). | No new registration path. `CreateUser` stays the only account creator, so every new account is admitted by `AssertRegistrationAllowed`. B04 and B11 add membership for **existing** accounts only. |
| B05 | `app/Support/OrganizationAccessExport.php` (from `020b66f`: exports memberships and every role of the organization with its permissions) and `tests/Feature/OrganizationExportTest.php:338` ("exports this organization's memberships and roles, and nothing from another") | Custom roles reach the export with no export code; B05 adds one test there proving it. |
| B05 | `App\Models\Role` (organization-scoped, `protected` flag), `RoleTemplate`, `SeedOrganizationRoles`, `SyncPermissions`, `App\Policies\RolePolicy` (`view` `:15`, `update` `:24`, `grant` `:37`, `delete` `:43`, protected roles refused), permissions `roles.view` and `roles.manage` (`app/Support/PermissionCatalog.php:68,140`), `config/permission.php:25,28` (teams on `organization_id`) | **No schema.** UI, actions and requests only. `rg "roles" routes/web.php` finds no role routes today. |
| B06, B16 | `App\Enums\KnownFeatures` with `enabledFor` (override, then config default, `:34-54`); `FeatureOverride`; Pennant `array` store (`config/pennant.php:13`); `Feature::define` loop and `API_RATE_TIER` define (`AppServiceProvider.php:188-202`, whose comment already expects billing to move tiers) | The plan becomes a middle layer in that resolution: override, then plan, then config default. No new flag store. |
| B07, B12 | `/api/v1` pipeline (`routes/api.php:21`: `auth:sanctum`, `EnsureTokenMatchesOrganization`, `EnforceOrganizationNetworkPolicy`, `LogApiRequest`, `ApplyRateTier`); `ResourceController` (registry-driven, foreign id 404, `read:` ability 403, `:54-63`); `ListsResources::listResource`/`findListed`; `ResourceQuery` (allowlisted `q`, `sort`, `dir`, `page`, `per`, `f`, `ResourceQuery.php:49`); `ApiAbilities::all()` (`read:<key>` from the registry, `ApiAbilities.php:23-32`); `OrganizationInvitationResource` | Writes reuse the same middleware stack and the same scoped query. Abilities extend `ApiAbilities`. `include` is added to `ResourceQuery` rather than installing a query-builder package (D3). |
| B08, B15 | `Organization` soft deletes and archive; activity log via `Activity` with the hash chain (`AppendToAuditChain`); `RowSecurity::bypass` (`app/Support/RowSecurity.php:53`); `config/install.php` prunable `layers` (`:21`, `ai` and `self`) | Billing audit entries go through the existing activity log. Billing becomes a third prunable install layer. |
| B13 | `TempUpload`, `ScanTempUpload` (`app/Jobs/ScanTempUpload.php:21`), `PromoteTempUpload` (refuses anything not `FileScanner::CLEAN`, `:20-29`), `UpdateOrganizationLogo` (promote, copy, delete temp, `:30-55`), `PurgesOrganizationFiles` contract + `organizations.file_purgers` | Media enters only through `PromoteTempUpload`. A media purger joins `file_purgers`. |
| B00, every task with an `organization_id` table | Since `27f2dce` the RLS migration has `PLATFORM_ROWS`, `EXCLUDED` (`organization_memberships`) and `INSERT_ONLY_NULL` lists (`:36-40`), and `RowSecurityConventionTest` checks three things (`:13` policy on every table, `:48` meaning of a nullable `organization_id`, `:73` policed tables whose model has no organization scope). B00's helper must apply the same policy text; every new table here has a non-null `organization_id` and a scoped model, so none joins those lists. RLS migration `2026_12_24_000100_enable_row_level_security.php` enumerates tables **once** at migrate time; `tests/Unit/Conventions/RowSecurityConventionTest.php:11` fails any `organization_id` table without the `organization_isolation` policy. `RowSecurity` has `enabled`, `sync`, `bypass`, `resync`, `reset`, `set` (`RowSecurity.php:29-101`), still no per-table helper; the adonis plan's promised `policyFor` helper was not shipped (`rg policyFor` has no hits). | B00 adds the helper before wave 1; every new create migration calls it. |
| every task | `FeaturesCoverageTest`, `FeaturesPathsTest`, `FeaturesPageTest`, `tests/Fixtures/features-allowlist.json` | Each task writes its own FEATURES.md lines (3a). |

## 1b. New dependencies (owner approval required)

Checked on Packagist with `composer show -a` on 2026-12-21:

| Package | Constraint | Evidence |
| --- | --- | --- |
| `laravel/cashier` | `^16.12` | v16.12.0 exists; requires php ^8.2, stripe/stripe-php ^17.4-^21, testbench ^10.8/^11 (Laravel 13). Pulls `stripe/stripe-php`, `moneyphp/money`, `symfony/polyfill-intl-icu`. |
| `spatie/laravel-medialibrary` | `^11.25` | 11.25.1 exists; requires php ^8.4, illuminate ^12/^13. Pulls `maennchen/zipstream-php`. |

`laravel/pennant` is already a direct dependency (`composer.json` require).
`spatie/laravel-query-builder` is **not** installed (default D3): `ResourceQuery`
already allowlists filter, sort, search and paging for `/api/v1`, and B12 adds
`include` there instead of a second query dialect.

## 2. Test strategy

Same as `todo/specs/adonis-adoption.md` section 2, which the owner approved
(Q5 there): each worker writes its own tests and passes its spec's targeted
Pest command plus a targeted `XDEBUG_MODE=coverage` run at 100% for its own
files; the docs gate (3a) is part of every deciding command; `composer test:fast` after each
wave's merges; the slow gates move to wave V.

Two things are specific to this plan:

- **No network in any test.** `--exactly=100.0` coverage has to be reached offline.
  - Stripe: tests never call Stripe. Webhooks are tested by posting signed
    payloads built in the test (`Stripe\Webhook` signature with a test secret
    from config). Outgoing calls (checkout session, portal, quantity update,
    cancel) go through one contract, `App\Billing\BillingGateway`, with a
    Cashier-backed implementation and a `FakeBillingGateway` bound in tests.
    The Cashier implementation is a thin adapter. It is covered offline, with no
    coverage exclusion (`.ai/rules/ci.md`: never lower a threshold): tests swap
    stripe-php's HTTP client through `\Stripe\ApiRequestor::setHttpClient()`
    (present on stripe-php `master`, `lib/ApiRequestor.php:1241`; not checked at
    the tag composer installs, so B08 confirms it first) for one that returns
    canned Stripe JSON and records requests. A live contract test (group
    `stripe`, skipped unless `STRIPE_SECRET` starts with `sk_test_`) is extra,
    not the coverage source.
  - DNS: `App\Domains\LooksUpTxtRecords` with `NativeTxtLookup`
    (`dns_get_record(..., DNS_TXT)`) and a fake bound in tests.
- **Billing is inert with blank keys.** `ZeroKeyBootTest` must keep passing: with
  `STRIPE_KEY`/`STRIPE_SECRET`/`STRIPE_WEBHOOK_SECRET` blank, billing routes 404,
  the gate middleware passes everything, and seat limits fall back to the
  config default plan.
- **UI tasks also run** `composer typescript:generate`, `php artisan wayfinder:generate`
  and `composer test:types` before they report done. tsc is kept out of status
  commands because a whole-project type error from another branch would turn them red.

## 3. Shared-file strategy

Identical mechanics to `todo/specs/adonis-adoption.md` section 3 (worktree per
worker, one Sonnet integrator, squash merge in fixed order, union merge for
list files via local `.git/info/attributes`, generated files regenerated, new
migrations only with pre-assigned timestamps). Existing migrations are not
edited: the D3 immutability rule needs a `Migration-Edit:` trailer, and nothing
here needs one.

### Wave 0b: dependency install (integrator), then B00 (one worker)

`composer.lock` cannot be union-merged, so no worker touches composer files.
After the owner's yes on 1b, the integrator on `main`:

1. `composer require laravel/cashier:^16.12 spatie/laravel-medialibrary:^11.25`.
2. `php artisan vendor:publish --tag=cashier-config`, `--tag=medialibrary-config`,
   and a row per new package (plus `stripe/stripe-php`) in `wiki/operations/packages.md`,
   which `tests/Feature/Docs/PackageInventoryTest.php:39` requires. **No package migration is
   published**: B01 writes the adapted ones. Cashier v16 does not auto-load its
   migrations (`CashierServiceProvider.php:138-139` only publishes them, read
   raw at the v16.12.0 tag).
3. Add `Cashier::ignoreRoutes()` to `AppServiceProvider::register` (B08 owns
   the route), and blank `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`,
   `CASHIER_CURRENCY` to `.env.example`.
4. `vendor/bin/pest tests/Feature/ZeroKeyBootTest.php tests/Feature/Docs/PackageInventoryTest.php --compact --no-coverage` green, then
   commit `chore(deps): add cashier and medialibrary` with `Todo: none`.
   Record the docs baseline for wave V: `php artisan wiki:audit` and keep
   the `undocumented` count from `wiki/_meta/audit.json` (20 at `bb35ead`).
   `composer test:deps` may flag the packages as unused until B01/B08/B13
   merge; that is checked in wave V, not here.
5. Then B00 (one Sonnet worker, section 7) builds the RLS helper on its own
   branch and is merged **before** any wave-1 worktree is created, because
   B01, B03, B07 and later B11 call it from their migrations.

### Union-merged list files (local `.git/info/attributes`)

```
lang/*/ui.php merge=union
config/conventions.php merge=union
config/install.php merge=union
app/Support/PermissionCatalog.php merge=union
routes/console.php merge=union
FEATURES.md merge=union
config/organizations.php merge=union
config/billing.php merge=union
```

### Hotspot ownership

| Shared file | Tasks that edit it (wave) |
| --- | --- |
| `routes/web.php` | B03(1) B05(1) B08(2) B10(2) B11(2) B13(2) B09(3) |
| `routes/api.php` | B12(2) only |
| `routes/console.php` (u) | B03(1) `domains:recheck`, B07(1) `api:prune-idempotency-keys`, B14(3) `billing:sync-seats` |
| `bootstrap/app.php` | B08(2) CSRF exception for the webhook path, then B15(3) middleware alias. B08 merges first |
| `app/Providers/AppServiceProvider.php` | B02(1) classifier binding, B03(1) TXT binding, B06(2) plan layer in the Pennant defines (`:188-202`), B08(2) `Cashier::useCustomerModel`, gateway binding, B10(2) resolver map entry (`:62-67`) |
| `app/Enums/KnownFeatures.php` | B06(2) `enabledFor` gains the plan layer; B16(3) adds the plan-gated cases |
| `app/Support/RowSecurity.php` | B00(0b) only |
| `app/Actions/ArchiveOrganization.php`, `app/Console/Commands/PurgeArchivedOrganizationsCommand.php` | B04(1) recount dispatch, then B08(2) subscription cancel |
| `app/Models/Organization.php` | B03(1) `domains()`, B08(2) `Billable`, B13(2) `HasMedia` |
| `app/Auth/Resolvers/SubdomainOrganizationResolver.php` | B02(1) only |
| `app/Actions/AcceptOrganizationInvitation.php`, `ReactivateOrganizationMembership.php`, `RemoveOrganizationMembership.php`, `LeaveOrganization.php`, `SuspendOrganizationMembership.php`, `DeleteAccount.php`, `DeleteUser.php`, `CreateOrganizationInvitation.php`, `app/Imports/OrganizationInvitationImport.php` | B04(1) only. Later tasks change behaviour behind B04's two seams, never these files |
| `app/Support/ApiAbilities.php` | B12(2) |
| `app/Support/PermissionCatalog.php` (u) | B03 `domains.manage`, B05 `ai.proposals.view_any`, B09 `billing.manage` |
| `config/organizations.php` (u) | B02 `apex_hosts`, B10 resolver docblock adds "domain" |
| `config/billing.php` (u, new) | B06 creates it; B14 `seat_*` keys; B15 `past_due_grace_days` |
| `config/conventions.php` (u) | one `non_resource_models` line per new model: B03, B07, B11, B13 |
| `resources/js/layouts/settings/layout.tsx` | B03 B05 (1), B11 (2), B09 (3) |
| `app/Http/Middleware/HandleInertiaRequests.php` | B15(3) (billing banner prop) |
| `app/Support/OrganizationExportManifest.php` | B07(1) adds `ApiIdempotencyKey` to `EXCLUDED_MODELS` (`:37`). The manifest picks up every `BelongsToOrganization` model by itself (`:51-56`), so `Subscription`, `Media`, `OrganizationDomain` and `OrganizationAccessRequest` join exports with no edit; `verification_token` is not matched by `SENSITIVE_COLUMN` (`:29`), which is acceptable because it is published in DNS anyway |
| `config/install.php` (u) `billing` layer | B08 creates; B01 B06 B09 B14 B15 B16 append |
| `lang/{en,nl}/ui.php` (u) | each UI task under its own top-level key |
| `FEATURES.md` (u) | every task, one paragraph in its section (3a); B09 adds the `### Billing` heading |
| `.ai/rules/platform-ops.md` | B12(2): the "read API is read-only" rule (`:37-41`) is rewritten |
| `tests/Feature/ApiErrorTest.php` | B12(2): the 405 test (`:72-77`) narrows to verbs still unrouted |
| `wiki/**` pages | the task named in its 3a row; two tasks touching one page append separate sections |
| `wiki/operations/commands.md`, `wiki/operations/packages.md` | B03 B07 B14 (commands rows); 0b (packages) |
| `.ai/rules/index.md` | B03 (`domains` row), B06 (`billing` row); each runs `php artisan agents:context` |
| `.ai/guidelines/*.blade.php` and generated `AGENTS.md`, nested `AGENTS.md`, `.claude/skills` | B08 (new `billing.blade.php`), B12 (`platform-ops.blade.php`). Generated files are never hand-merged: on conflict the integrator re-runs `php artisan boost:install --guidelines --skills --no-interaction` and `php artisan agents:context` outside the sandbox |
| `.ai/rules/*.md`, `.ai/skills/*/SKILL.md` | per the 3a table; distinct lines per task |
| `SECURITY.md` | B03, B08, B10 (one section each) |
| `README.md` | B08 (one bullet) |
| `lang/*/ui.php` `site.section_titles` | B09 (`billing`) |
| `todo/*.status.json` | integrator only |
| **Shared with the invite-token work (`594fc19`)** | `app/Actions/CreateUser.php` (B04 must not edit; it reaches the chokepoint through `AcceptOrganizationInvitation`), `app/Actions/AssertRegistrationAllowed.php` (read-only for this plan), `app/Actions/AcceptOrganizationInvitation.php` (B04), `app/Http/Controllers/OrganizationInvitationAcceptanceController.php` and `app/Http/Controllers/UserController.php` (B04 only if the seat error needs surfacing; B11 for the post-register "join your team" redirect in open mode), `tests/Feature/SignupModeTest.php` (B04 appends; must stay green unchanged), `resources/js/pages/user/create.tsx` and `resources/js/pages/organization-invitation/show.tsx` (B14 seat-full message), `wiki/operations/ops-signup-modes.md` (B04, B11 sections), `app/Models/OrganizationInvitation.php` (`findByToken`; B12 must never return a raw token) |
| **Shared with the export work (`020b66f`)** | `app/Support/OrganizationAccessExport.php` (read-only; B05 relies on it), `tests/Feature/OrganizationExportTest.php` (B05 appends), `app/Support/OrganizationExportManifest.php` (B07 `EXCLUDED_MODELS`) |
| **Uncommitted on `main` right now (another session)** | `app/Resources/Definitions/AiConfirmTokenResource.php`, `app/Support/OrganizationAccessExport.php`, `app/Support/ResourceFilter.php`, `config/conventions.php`, `database/seeders/DemoSeeder.php`, `app/Models/OrganizationExport.php`, `app/Actions/UpdateOrganizationLogo.php`, `app/Console/Commands/VerifyAuditChainCommand.php`, `app/Http/Controllers/Admin/AdminWaitlistController.php` (`git status --short` at review). The start gate's clean-tree check holds Wave 0b until these are committed; B05 (`AiConfirmTokenPolicy`, export test), B07 (manifest) and B13 (logo action is the media pattern) re-read them at worktree creation. |

### 3a. Definition of done: docs, frontend and features in every task

A task is done only when its code, its docs and its screens land in the same
branch. There is no docs wave; wave V only checks completeness (section 9).
Each task spec in section 7 lists the exact files under **Done also means**.
The layers:

| Layer | What every task does | Checked by |
| --- | --- | --- |
| Features site | One paragraph in its assigned `FEATURES.md` section naming each new route name, `app/Actions/*` class, command, flag and `config/*.php` file. New `###` headings only where section 7 says so (B09 `### Billing`), with `ui.site.section_titles.<slug>` in `lang/en` and `lang/nl` (`LoadFeatureSections.php:136-140`). | `FeaturesCoverageTest`, `FeaturesPathsTest`, `FeaturesPageTest` |
| Developer docs | The `wiki/` pages named in its spec, each claim citing a file, `code_refs` as file paths (never directories), `updated:` bumped; `SECURITY.md`/`README.md` where named. | `php artisan wiki:lint`; `php artisan wiki:audit` then `jq -e '(.stale \| length) == 0 and (.orphaned \| length) == 0' wiki/_meta/audit.json` |
| Agent docs | `.ai/rules/*.md` lines, `.ai/rules/index.md` globs for new directories, `.ai/skills/*/SKILL.md` steps; a `.ai/guidelines/*.blade.php` change is followed by `php artisan boost:install --guidelines --skills --no-interaction` and `php artisan agents:context` (outside the sandbox). | `AgentDocPathsTest`, `GuidelinesAreCurrentTest`, `NestedAgentContextTest` |
| Commands | A `### Commands` row in FEATURES.md and a row in `wiki/operations/commands.md` for each new artisan command. | `CommandsAreDocumentedTest` |
| Frontend | Inertia pages under `resources/js/pages/<resource>/`, the settings nav (`resources/js/layouts/settings/layout.tsx`), strings in `lang/en/ui.php` **and** `lang/nl/ui.php` under the task's key, `#[TypeScript]` Data classes, then `composer typescript:generate` and `php artisan wayfinder:generate`. | the task's feature tests (Inertia component + props), `composer test:types` before reporting |

**Deciding commands now include the docs gate.** The adonis plan kept the
FEATURES.md gate out of status commands so one task's missing sentence could
not turn another's status red. The owner chose the stricter rule here: every
status command is the task's own tests, plus the four docs tests, plus any
docs tests its spec names, then `wiki:lint` and the `wiki:audit` check. Side
effect, accepted: after a later merge breaks a shared docs gate, earlier
statuses go red on recheck until it is fixed. `wiki:audit` compares against
commits, so its stale check is meaningful after the worker's own commit and
after the integrator's squash, not on a dirty tree.

| Section of FEATURES.md | Tasks |
| --- | --- |
| `### Organizations` | B03, B04, B05, B11, B13 |
| `### Multi-tenancy` | B00, B01, B02, B10 |
| `## Platform` | B07, B12 (edits the `/api/v1` paragraph), B08 (moved by B09) |
| `### Billing` (new, under `## Platform`) | B09 creates; B14, B15 append |
| `### Feature flags` | B06, B16 |
| `### Commands` (table) | B03, B07, B14 |
| `## Not included` | wave V: removes billing, write API and media library once all are merged (`FEATURES.md:1018-1033`); `wiki/decisions/not-included.md` updated with it |

## 4. Per-task rules every worker loads

As adonis section 4 (AGENTS.md, `.ai/rules/index.md` and every matching rule,
`testing-gates`, `org-access` for organization-owned work, `database-design`
for migrations; build exactly the approved section 5 text). Standing rules:
`feat(<scope>)` commits with `Todo: none` on the worker branch; every policy
checks both gates; every new model gets a factory and a resource adapter or a
`non_resource_models` reason; new permissions go in the catalog; cache keys via
`$organization->cacheKey()` with finite TTLs; strings in `lang/en` and
`lang/nl`; no hex or duration literals in TS; Wayfinder helpers; every Inertia
payload a `#[TypeScript]` Data class; a foreign id is a 404; never log a
token, Stripe key, webhook secret, signature or verification token.

Added for this plan:

- **RLS:** every create migration for a table with `organization_id` ends with
  `RowSecurity::protectTable('<table>')` and its `down()` calls
  `RowSecurity::unprotectTable` (B01 ships both; no-op off pgsql).
- **Cross-organization lookups** (Stripe webhook → organization, host →
  organization, email domain → organization) run inside `RowSecurity::bypass`
  and `withoutOrganizationScope()`, each with a comment naming why.
- **Attack-review tasks:** B03, B05, B08, B10, B11, B12, B14 (section 8).

## 5. Schema design: one approval for Wave 0

Conventions as adonis section 5 (UUID keys, `foreignUuid` + leading index,
`organization_id` leads an index on organization-owned tables, statuses are
strings cast to enums, UTC timestamps, lower-case email/domain with a check
constraint on pgsql/mysql, `down()` reverses, runs on pgsql/SQLite/MySQL). A
table a package publishes keeps the package's key (`database.md:44-45`).
**Approve or amend the whole block.**

### 5.1 Cashier customer columns on `organizations` (B01)
`2026_12_26_000100_add_billing_columns_to_organizations_table.php`
(adapted from Cashier v16.12.0 `2019_05_03_000001_create_customer_columns.php`, which targets `users`)
```text
organizations  + stripe_id      string      null, index   (null = never checked out)
               + pm_type        string      null          (null = no card on file)
               + pm_last_four   string(4)   null
               + trial_ends_at  timestamp   null          (null = no generic trial)
```

### 5.2 `subscriptions` (B01): organization-owned, package key
`2026_12_26_000110_create_subscriptions_table.php` (from Cashier `..._000002`; `user_id` becomes `organization_id`)
```text
subscriptions                organization-owned
  id               bigIncrements   primary key (package key)
  organization_id  uuid        not null, references organizations, cascade on delete
  type             string      not null   ('default')
  stripe_id        string      not null, unique   (Stripe's id is global)
  stripe_status    string      not null   (Stripe's value set; not cast, Cashier owns it)
  stripe_price     string      null       (null = multi-price subscription)
  quantity         integer     null       (null = multi-price; else billed seats)
  trial_ends_at    timestamp   null
  ends_at          timestamp   null       (null = not cancelled)
  created_at, updated_at
  index  (organization_id, stripe_status)
  RLS    organization_isolation policy (pgsql)
```
Cashier's `Billable` resolves the owner key from `Organization::getForeignKey()`,
which is `organization_id` (not checked against Cashier source beyond the
migration; B01's first test proves it).

### 5.3 `subscription_items` (B01): package table, no organization column
`2026_12_26_000120_create_subscription_items_table.php` (Cashier `..._000003` plus `2025_06_06_000004/5`)
```text
subscription_items
  id               bigIncrements   primary key (package key)
  subscription_id  unsignedBigInteger not null, references subscriptions, cascade on delete
  stripe_id        string      not null, unique
  stripe_product   string      not null
  stripe_price     string      not null
  meter_id         string      null    (null = not metered)
  meter_event_name string      null
  quantity         integer     null
  created_at, updated_at
  index  (subscription_id, stripe_price)
```
Not covered by RLS (no `organization_id`), like Spatie's `team_id` tables;
reachable only through its subscription. The package stub has no foreign key
constraint; this design adds one (cascade) so a purged organization leaves no
orphans.

### 5.4 `media` (B01): package table, adapted for UUID models and organization scope
`2026_12_26_000130_create_media_table.php` (from medialibrary 11.25.1 `create_media_table.php.stub`)
```text
media                        organization-owned
  id                    bigIncrements   primary key (package key)
  organization_id       uuid        not null, references organizations, cascade on delete
  model_type            string      not null   } uuidMorphs('model'), not morphs():
  model_id              uuid        not null   } every model here has a UUID key
  uuid                  uuid        null, unique   (package column)
  collection_name       string      not null
  name                  string      not null
  file_name             string      not null
  mime_type             string      null
  disk                  string      not null
  conversions_disk      string      null
  size                  unsignedBigInteger not null
  manipulations         json        not null
  custom_properties     json        not null
  generated_conversions json        not null
  responsive_images     json        not null
  order_column          unsignedInteger null, index
  created_at, updated_at   nullable (package)
  index  (organization_id, model_type, model_id)
  index  (model_type, model_id)   (from uuidMorphs)
  RLS    organization_isolation policy (pgsql)
```
A custom `App\Models\Media` extends Spatie's and uses `BelongsToOrganization`,
so the fail-closed scope covers it. Files go when the organization goes, through
a `PurgeOrganizationMedia` purger.

### 5.5 `organization_domains` (B03): one table for email-domain join and custom hosts
`2026_12_26_000200_create_organization_domains_table.php`
```text
organization_domains         organization-owned
  id                  uuid        primary key
  organization_id     uuid        not null, references organizations, cascade on delete
  domain              string(253) not null, lower case, no trailing dot (check organization_domains_domain_lowercase on pgsql/mysql)
  purpose             string(20)  not null, cast to DomainPurpose (email | host)
  verification_token  string(64)  not null   (random; published as TXT "starter-verify=<token>" at _starter-verify.<domain>)
  verified_at         timestamp   null       (null = not verified, or verification lost on recheck)
  last_checked_at     timestamp   null       (null = never checked)
  failed_checks       unsignedSmallInteger not null, default 0   (consecutive rechecks that missed the record)
  join_mode           string(20)  null, cast to DomainJoinMode (auto | request)   (null = no domain join; only for purpose = email)
  join_role           string(125) null       (role name like organization_invitations.role; null = organization default role)
  created_by_id       uuid        null, references users, set null on delete
  created_at, updated_at
  unique  (organization_id, domain, purpose)           also the organization_id-leading index
  partial unique (domain, purpose) where verified_at is not null
                                                       pgsql/SQLite partial index; MySQL expression key part; own test
  index   (verified_at, last_checked_at)               recheck sweep
  index   (created_by_id)
  RLS     organization_isolation policy (pgsql)
```
- **Why one table:** items 3 and 7 both need "prove control of a DNS name by
  TXT, recheck it, lose it on failure". `purpose` separates the uses: verifying
  `acme.com` for email join proves nothing about serving `app.acme.com`, and
  the reverse, so one row per name and purpose.
- **Uniqueness without squatting:** unverified claims never block another
  organization (no global unique on unverified rows). Only one organization can
  hold a *verified* (domain, purpose). Verifying a name another organization
  already holds verified fails with the same generic message as a missing
  record, so the response never reveals who holds a domain.
- **Free-mail refusal:** `purpose = email` refuses a config list of public
  providers (`gmail.com`, `outlook.com`, ...) at validation.

### 5.6 `organization_access_requests` (B11)
`2026_12_26_000300_create_organization_access_requests_table.php`
```text
organization_access_requests organization-owned
  id                      uuid        primary key
  organization_id         uuid        not null, references organizations, cascade on delete
  user_id                 uuid        not null, references users, cascade on delete
  organization_domain_id  uuid        null, references organization_domains, set null on delete   (null = domain row removed since)
  status                  string(20)  not null, default 'pending', cast to AccessRequestStatus (pending | approved | rejected | withdrawn)
  decided_by_id           uuid        null, references users, set null on delete   (null = undecided, or decider deleted)
  decided_at              timestamp   null       (null = undecided)
  created_at, updated_at
  partial unique (organization_id, user_id) where status = 'pending'   per-driver; own test
  index   (organization_id, status, created_at)     approval screen
  index   (user_id)
  index   (organization_domain_id)
  index   (decided_by_id)
  RLS     organization_isolation policy (pgsql)
```

### 5.7 `api_idempotency_keys` (B07)
`2026_12_26_000400_create_api_idempotency_keys_table.php`
```text
api_idempotency_keys         organization-owned
  id               uuid        primary key
  organization_id  uuid        not null, references organizations, cascade on delete
  token_id         uuid        not null, references personal_access_tokens, cascade on delete
  key              string(255) not null   (the Idempotency-Key header, as sent)
  request_hash     string(64)  not null   (sha256 of method + path + canonical body)
  response_status  unsignedSmallInteger null   (null = first request still in flight)
  response_body    json        null       (null = in flight; never holds a secret: write responses carry none)
  expires_at       timestamp   not null   (created + config api.idempotency_hours, default 24)
  created_at, updated_at
  unique  (organization_id, token_id, key)          also the organization_id-leading index
  index   (token_id)
  index   (expires_at)                              prune sweep
  RLS     organization_isolation policy (pgsql)
```
Why a table, not `Cache::lock`: the replay must survive cache eviction
(`.ai/rules/cache.md`: a cached value can vanish at any time), and the unique
index is the race guard.

### 5.8 Named exceptions to the database rules

`database.md:35-40` asks a unique index on organization-owned data to include
`organization_id`. No test enforces that rule (`SchemaConventionTest.php`
covers the two index rules, and the gap query in the `database-design` skill,
`SKILL.md:114-126`, does not look at unique indexes), so no gate is edited and
no `Gate-Change:` trailer is needed. The exceptions are deliberate:

- `subscriptions.stripe_id unique`, `subscription_items.stripe_id unique`: Stripe ids are global; the package maps a webhook to one row by them.
- `media.uuid unique`: package column, globally random.
- `organization_domains (domain, purpose) partial unique where verified_at is not null`: global on purpose, one organization owns a verified name. The error never names the holder (5.5).

Every foreign key and every `organization_id` also has a non-partial index that
leads with it, because the gap query does not count partial indexes.

### 5.9 No schema

- **Roles (B05):** `roles` already has `organization_id` and `protected`.
- **Plans (B06):** the catalog is `config/billing.php`; an organization's plan is
  derived from its active subscription's `stripe_price`.
- **Host classifier (B02), domain resolver (B10), grace gate (B15):** read existing rows.

## 6. Waves at a glance

| Wave | Tasks (merge order) | Parallel | Depends on |
| --- | --- | --- | --- |
| 0 | start gate (section 1: clean tree, nothing unpushed, Orca session c2c78494 idle); owner: approve 1b and section 5, confirm defaults in section 10, approve worker count, commit plan files | 0 | none |
| 0b | integrator: dependency install (section 3), then B00 RLS helper, merged before wave 1 | 1 | wave 0 |
| 1 | B01 package schema + RLS helper → B02 host classifier → B04 member chokepoint → B03 domain verification → B07 idempotency keys → B05 role builder | 6 | 0b |
| R1 | Opus review + attack-review B03, B05 | 1 | wave 1 |
| 2 | B06 plan catalog + Pennant → B08 billing core + webhook → B10 domain resolver → B11 domain join + access requests → B12 write API → B13 media library | 6 | B01 for B06/B08/B13; B02+B03 for B10; B03+B04 for B11; B04+B07 for B12. B06 and B08 run in parallel: B08 needs B06 only through the cache key name frozen in this spec |
| R2 | Opus review + attack-review B08, B10, B11, B12 | 1 | wave 2 |
| 3 | B09 billing page → B14 seats → B15 grace gate → B16 plan gates | 4 | B06+B08 for all; B04 for B14; B05/B10/B11/B12 for B16 |
| R3 | Opus review + attack-review B14 (and B09 checkout redirect) | 1 | wave 3 |
| V | final verification (section 9), including the docs-completeness check (status phase V1) | 1 integrator + 1 reviewer | R3 |

## 7. Task specs

Common fields: **Tier** `sonnet`; commit message by the integrator; "Owns" =
files created or modified; "Shared" = hotspot edits at their anchor. Every
done-check also runs the FEATURES.md gate, kept out of the status command.

---

### Wave 0b

#### B00: RLS helper for tables created after the RLS migration
- **Command (decides it):** `vendor/bin/pest tests/Unit/Support/RowSecurityProtectTableTest.php tests/Unit/Conventions/RowSecurityConventionTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** the 0b deps commit. **Skills:** database-design. **Rules:** app, database, migrations.
- **Owns:** `app/Support/RowSecurity.php`: `protectTable(string $table): void` and `unprotectTable(string $table): void`, the same three statements as `2026_12_24_000100_enable_row_level_security.php` for one table, pgsql only (no-op elsewhere). The table name is checked against `information_schema.tables` in the current schema before it is quoted into the statement; an unknown name throws. `tests/Unit/Support/RowSecurityProtectTableTest.php` (group `pgsql` for the policy assertions; the no-op path on SQLite).
- **Behaviour:** idempotent (`DROP POLICY IF EXISTS` first). `RowSecurityConventionTest` unchanged and green.

### Wave 1
- **Done also means (docs, frontend, features):**
  - FEATURES.md: one sentence in `### Multi-tenancy` naming `RowSecurity::protectTable`.
  - Wiki: `wiki/operations/ops-row-level-security.md` (new section "Tables added later", `code_refs` already holds `app/Support/RowSecurity.php`; bump `updated`).
  - Agent docs: `.ai/rules/database.md` gains one rule ("a create migration for an `organization_id` table calls `RowSecurity::protectTable`"); `.ai/skills/database-design/SKILL.md` names the call in its migration step.
  - Frontend: none.

#### B01: Package schema (Cashier, media)
- **Command (decides it):** `vendor/bin/pest tests/Feature/Billing/BillingSchemaTest.php tests/Unit/Conventions/RowSecurityConventionTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** B00. **Skills:** database-design. **Rules:** app, database, migrations, models-migrations.
- **Owns:** migrations 5.1-5.4 (5.2 and 5.4 call `RowSecurity::protectTable`); `app/Models/Subscription.php`, `app/Models/SubscriptionItem.php` (extend Cashier's, `Subscription` uses `BelongsToOrganization`); `app/Models/Media.php` (extends Spatie's, `BelongsToOrganization`, `HasUuids` off since the package key is bigint); factories for all three; `config/media-library.php` `media_model`.
- **Shared:** `config/conventions.php` lines for `SubscriptionItem` (no organization column, reached through its subscription).
- **Behaviour:** `migrate`, `rollback`, `migrate` clean on pgsql and SQLite; `bin/check-migrations` clean. `RowSecurityConventionTest` stays green with the two new organization tables. `BillingSchemaTest` proves `Organization`'s foreign key name is `organization_id` for Cashier and that `Media` with a UUID `model_id` round-trips.
- **Tests:** the three files above.
- **Done also means:**
  - FEATURES.md: one sentence in `### Multi-tenancy` (subscriptions and media are organization-owned and under RLS).
  - Wiki: `wiki/domains/models.md` (adds `Subscription`, `SubscriptionItem`, `Media` to the model list and `code_refs`).
  - Agent docs: `.ai/rules/database.md` names the package-key exception (5.8) in one line.
  - Frontend: none.

#### B02: Host classifier (item 8)
- **Command:** `vendor/bin/pest tests/Unit/Support/HostClassifierTest.php tests/Feature/SubdomainResolverTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** none. **Rules:** app, bootstrap, http-routes.
- **Owns:** `app/Support/HostClassifier.php` (`classify(string $host): HostKind`), `app/Enums/HostKind.php` (`Apex | OrganizationSubdomain | CustomDomain | Unknown`), `app/Auth/Resolvers/SubdomainOrganizationResolver.php` (uses the classifier; keeps the reserved-label guard and membership check).
- **Shared:** `config/organizations.php` key `apex_hosts` (default: the host of `app.url`; a list, so `www.` and a marketing host can be apex too); `AppServiceProvider` singleton binding.
- **Behaviour:** host is lower-cased, port and trailing dot stripped. `Apex` = in `apex_hosts`. `OrganizationSubdomain` = exactly one label left of an apex host and not reserved. `CustomDomain` = anything else that is not an IP literal. `Unknown` = IP literal or empty. Multi-label subdomains (`a.b.example.test`) are `Unknown`, not a slug. Existing subdomain behaviour is unchanged (existing resolver tests stay green).
- **Tests:** classifier table test incl. ports, uppercase, IP literals, reserved labels, nested labels; resolver feature test.
- **Done also means:**
  - FEATURES.md: one paragraph in `### Multi-tenancy` (host kinds, `organizations.apex_hosts`).
  - Wiki: `wiki/domains/organization-resolvers.md` (section "Host classifier"; add `app/Support/HostClassifier.php`, `app/Enums/HostKind.php` to `code_refs`).
  - Agent docs: `.ai/rules/bootstrap.md` one line: host checks go through `HostClassifier`, never string matching on `app.url`.
  - Frontend: none.

#### B04: One chokepoint for joining and a recount seam (supports items 2 and 3)
- **Command:** `vendor/bin/pest tests/Feature/SignupModeTest.php tests/Feature/Controllers/OrganizationInvitationAcceptanceControllerTest.php tests/Unit/Actions/OrganizationInvitationLifecycleTest.php tests/Feature/AddOrganizationMemberTest.php tests/Feature/SeatRecountDispatchTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** high. **Depends on:** none. **Skills:** org-access. **Rules:** app, actions.
- **Owns:**
  - `app/Actions/AddOrganizationMember.php`: `handle(Organization, User, string $roleName): OrganizationMembership`. Membership `firstOrCreate`, role assign inside `runAs`, sets `current_organization_id` when null (the body moved out of `AcceptOrganizationInvitation.php:39-65`). Calls `SeatGuard::assertCanAdd($organization)` first.
  - `app/Contracts/SeatGuard.php` with `assertCanAdd(Organization, int $adding = 1): void` and `UnlimitedSeatGuard` (always passes) bound by default. B14 replaces the binding.
  - `app/Jobs/RecountOrganizationSeats.php` (`ShouldBeUnique` per organization, `afterCommit`), whose `handle` calls `SeatSync::sync(Organization)`; `app/Contracts/SeatSync.php` + `NullSeatSync`. B14 replaces the binding.
  - Call sites: `AcceptOrganizationInvitation`, `ReactivateOrganizationMembership` (guard + recount), `CreateOrganizationInvitation` and `OrganizationInvitationImport::handle` (guard only, counting pending invitations as `adding`), and a recount dispatch in `RemoveOrganizationMembership`, `LeaveOrganization`, `SuspendOrganizationMembership`, `DeleteAccount` (once per affected organization, from the ids at `:84`), `DeleteUser`, `ArchiveOrganization`.
- **Admission rule (owner, via coordinator 2026-12-21):** every admission of a person who has no account goes through `AssertRegistrationAllowed`, which already sits inside `CreateUser` (`CreateUser.php:34`). `AddOrganizationMember` therefore accepts only a persisted `User` that `CreateUser` made (it throws on an unsaved model) and never creates an account itself. In `invite_only` and `waitlist` modes a new account is refused before any membership is attempted, whatever the domain or invitation state; an existing account can still be added.
- **Behaviour:** with the default bindings nothing changes for users: every existing membership, invitation and `SignupModeTest` test stays green. `CreateOrganization`'s owner membership does **not** go through the seat guard (an organization always has its owner). `CreateUser`'s invitation acceptance (`:45-48`) now reaches `AddOrganizationMember` through `AcceptOrganizationInvitation`, so registering with a token hits the seat guard inside the same transaction: a full organization rolls back the new account too, and the register form shows the seat error.
- **Signup-mode tests** (`tests/Feature/AddOrganizationMemberTest.php`, a dataset over `SignupMode::cases()`): open, invite_only and waitlist each (a) refuse a new account that has no admission proof, (b) add an existing account through the chokepoint, (c) in invite_only, register with a token and join through the chokepoint; waitlist registration on an invitation is still refused (`AssertRegistrationAllowed.php:38`).
- **Tests:** chokepoint behaviour (idempotent, role assigned, guard consulted, guard exception propagates with no row written); a bulk-remove test proving one dispatch per organization through the per-member actions (`ShouldBeUnique` collapses them); one test per removal site asserting `RecountOrganizationSeats` was dispatched for the right organization (`Queue::fake`).
- **Done also means:**
  - FEATURES.md: one paragraph in `### Organizations` (one join path, seat guard and recount seams).
  - Wiki: `wiki/domains/organization-membership-lifecycle.md` (section "Joining and seat seams"; `code_refs` add `app/Actions/AddOrganizationMember.php`, `app/Contracts/SeatGuard.php`, `app/Contracts/SeatSync.php`, `app/Jobs/RecountOrganizationSeats.php`).
  - Agent docs: `.ai/rules/app.md` rule "a member joins only through `AddOrganizationMember`; a change to who is active dispatches `RecountOrganizationSeats`"; `.ai/skills/org-access/SKILL.md` same, in its membership step.
  - Frontend: none (behaviour unchanged with default bindings).

#### B03: Shared domain verification (items 3 and 7). Attack-review.
- **Command:** `vendor/bin/pest tests/Feature/OrganizationDomainTest.php tests/Feature/Console/RecheckDomainsCommandTest.php tests/Unit/Domains/DomainVerifierTest.php tests/Unit/Models/OrganizationDomainTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php tests/Feature/Docs/CommandsAreDocumentedTest.php tests/Feature/Docs/NestedAgentContextTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** high. **Depends on:** B00. **Skills:** database-design, org-access, attack-review. **Rules:** app, database, models, policies, http-routes, ux.
- **Owns:** migration 5.5; `app/Models/OrganizationDomain.php` + factory; `app/Enums/DomainPurpose.php`, `app/Enums/DomainJoinMode.php`; `app/Domains/LooksUpTxtRecords.php`, `NativeTxtLookup.php`; `app/Actions/AddOrganizationDomain.php`, `VerifyOrganizationDomain.php`, `RemoveOrganizationDomain.php`; `app/Console/Commands/RecheckDomainsCommand.php` (`domains:recheck`); `app/Policies/OrganizationDomainPolicy.php`; `OrganizationDomainController` (index, store, verify, destroy); requests; `OrganizationDomainData`; `resources/js/pages/settings/domains.tsx`; `config/domains.php` (`txt_prefix`, `public_email_providers`, `recheck_max_failures` default 3).
- **Shared:** `routes/web.php` settings group (`settings/domains` GET/POST, `settings/domains/{domain}/verify` POST, `settings/domains/{domain}` DELETE); `PermissionCatalog` `domains.manage`; `Organization::domains()`; `routes/console.php` daily `domains:recheck`; settings nav; `lang` key `organization_domains`; TXT binding in `AppServiceProvider`.
- **Behaviour:**
  - Add: validates a hostname (IDN to punycode, lower case, no scheme/port/path, not an apex host, not under an apex host, not an IP); email purpose refuses public providers.
  - Verify: looks up `_starter-verify.<domain>` TXT and compares with `hash_equals`. Rate-limited per organization (10/hour). On success sets `verified_at` unless another organization holds that (domain, purpose) verified; that case and "record missing" return the same message.
  - Recheck: a verified row whose record is missing `recheck_max_failures` times in a row loses `verified_at` and the organization's domain managers get a notification. Runs cross-organization inside `RowSecurity::bypass`.
  - Every add, verify, loss and removal writes an activity entry; the token never appears in it.
  - Foreign id is 404; non-manager is 403 (both gates).
- **Attack-review focus:** takeover via unverified claim, verification-token leak, DNS rebinding/timeouts (lookup timeout, no recursion into CNAME chains beyond the resolver's), enumeration through error text, partial unique race (two orgs verifying the same second).
- **Done also means:**
  - FEATURES.md: one paragraph in `### Organizations` naming every new route and action, and `config/domains.php`; a row for `domains:recheck` in `### Commands`.
  - Wiki: new `wiki/domains/organization-domains.md` (TXT record format, recheck and loss, uniqueness without squatting; `code_refs` = every file in Owns except the page and tests); `wiki/operations/commands.md` row for `domains:recheck`.
  - SECURITY.md: section "Domain verification" (what a verified domain grants, how loss works).
  - Agent docs: new `.ai/rules/domains.md` (TXT lookups only through `LooksUpTxtRecords`; never reveal which organization holds a domain); `.ai/rules/index.md` row `app/Domains/**, app/Models/OrganizationDomain.php, config/domains.php`; then `php artisan agents:context` (nested AGENTS.md).
  - Frontend: `resources/js/pages/organization-domain/index.tsx` (list, add, verify, remove; shows the TXT record to publish); settings nav entry "Domains" in `resources/js/layouts/settings/layout.tsx`; `lang/en/ui.php` and `lang/nl/ui.php` key `organization_domains`; `composer typescript:generate` and `php artisan wayfinder:generate`.

#### B07: Idempotency keys for the API (item 4 foundation)
- **Command:** `vendor/bin/pest tests/Feature/Api/IdempotencyKeyTest.php tests/Feature/Console/PruneIdempotencyKeysCommandTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php tests/Feature/Docs/CommandsAreDocumentedTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** B00. **Skills:** platform-ops, database-design. **Rules:** platform-ops, app, database, http-routes.
- **Owns:** migration 5.7; `app/Models/ApiIdempotencyKey.php` + factory; `app/Http/Middleware/EnforceIdempotencyKey.php`; `app/Console/Commands/PruneIdempotencyKeysCommand.php`; `config/api.php` keys `idempotency_hours`, `idempotency_required` (default true for POST).
- **Shared:** `routes/console.php` hourly prune; `config/conventions.php` line.
- **Behaviour:** applies to POST/PATCH/DELETE only. Missing header on POST = 400 when required. First request inserts the row (unique index is the lock), runs, stores status + body. Replay with same hash returns the stored response with `Idempotency-Replayed: true`. Same key, different hash = 422. Replay while in flight = 409. 5xx responses are not stored (row deleted so the client may retry). Keys are per token. The header value is never logged.
- **Tests:** each branch above, plus two tokens using the same key independently. The middleware is tested on a test-only route here; B12 wires it.
- **Done also means:**
  - FEATURES.md: one paragraph in `## Platform` (Idempotency-Key semantics, `config/api.php` keys); a `### Commands` row for `api:prune-idempotency-keys`.
  - Wiki: new `wiki/operations/ops-write-api.md` (idempotency section; B12 adds the rest; `code_refs` = the middleware, model, command); `wiki/operations/commands.md` row.
  - Agent docs: `.ai/rules/platform-ops.md` line: every write route carries `EnforceIdempotencyKey`.
  - Frontend: none.

#### B05: Self-serve role builder (item 5). Attack-review.
- **Command:** `vendor/bin/pest tests/Feature/OrganizationExportTest.php tests/Unit/Conventions/NoRoleNameChecksTest.php tests/Feature/Ai/AiProposalInboxTest.php tests/Feature/OrganizationRoleTest.php tests/Feature/RoleEscalationTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** high. **Depends on:** none. **Skills:** org-access, ux-kit, attack-review. **Rules:** app, actions, policies, http-routes, ux.
- **Owns:** `app/Policies/AiConfirmTokenPolicy.php` (`viewAll`), `tests/Unit/Conventions/NoRoleNameChecksTest.php`, `app/Actions/CreateOrganizationRole.php`, `UpdateOrganizationRole.php` (name + permissions), `DeleteOrganizationRole.php`; `OrganizationRoleController` (index, create, store, edit, update, destroy); requests; `OrganizationRoleData`, `PermissionGroupData` (from `PermissionCatalog`, grouped); `resources/js/pages/settings/roles/{index,edit}.tsx`; a `RoleResource` definition for the list if the spine needs it (else `non_resource_models` stays as is).
- **Shared:** `routes/web.php` settings group (`settings/roles` resource routes); settings nav; `lang` key `organization_roles`; `PermissionCatalog` `ai.proposals.view_any`; `tests/Feature/OrganizationExportTest.php` (one appended test).
- **Reuses:** `RolePolicy` (`view`, `update`, `delete`, protected refusal), `roles.view`, `roles.manage`.
- **Behaviour:**
  - Permissions offered are exactly `PermissionCatalog`; an unknown name is 422.
  - **No escalation:** an editor can grant only permissions they hold themselves; `roles.manage` cannot be granted by someone who lacks it.
  - Protected roles (Owner etc.) are read-only; their permissions show but cannot be edited.
  - Name unique per organization (case-insensitive), not a template name collision with a protected role.
  - Rename rewrites `organization_invitations.role` for pending invitations in the same transaction (invitations carry the role by name, `OrganizationInvitation.php:21`); after B11 merges, B16 extends the same rewrite to `organization_domains.join_role`.
  - Delete refused (422) while a member holds the role or a pending invitation names it.
  - Permission cache reset after every change (`PermissionRegistrar::forgetCachedPermissions`).
  - Audit entry per create/update/delete with the permission diff.
- **Role-name checks become permissions.** `rg -n "hasAnyRole|hasRole\(" app` at `01825f0` finds three hits:
  | Hit | What it decides | Change |
  | --- | --- | --- |
  | `app/Policies/AiConfirmTokenPolicy.php:44` `hasAnyRole(['Owner', 'Admin'])` in `viewAll` | who sees every member's AI proposals | **Replace** with `$user->can('ai.proposals.view_any')`. New `PermissionDefinition('ai.proposals.view_any', 'AI', ...)` in `PermissionCatalog`. The name must not end in `view`: the Member template takes `PermissionCatalog::endingWith('view')` (`database/seeders/RoleTemplateSeeder.php:36`). Owner gets it (all, `:22`) and Admin gets it (all minus delete/export, `:29`) with no seeder edit. Existing organizations get it on re-seed only; kit databases are disposable, so no backfill. |
  | `app/Actions/TransferOrganizationOwnership.php:42` `hasRole($owner)` | is the actor the owner | **Keep.** It compares against the protected owner role row looked up by `protected = true` (`:36-38`), not a name string; ownership is an identity, not a grantable capability. Named as a `Known limit:` docblock line. |
  | `app/Actions/AssertNotLastActiveOwner.php:47` `hasRole($this->ownerRole(...))` | last-owner guard | **Keep**, same reason. |
  A convention test (`tests/Unit/Conventions/NoRoleNameChecksTest.php`) fails on any new `hasAnyRole([`/`hasRole('` with a string literal in `app/`, allowlisting the two owner-identity calls by file.
- **Export:** a custom role and its permissions appear in the organization export through `OrganizationAccessExport` with no export change; B05 adds a test to `tests/Feature/OrganizationExportTest.php` ("exports a custom role with its permissions").
- **Attack-review focus:** escalation via self-edit of own role, cross-org role id, granting through a role the editor holds, race between delete and assign, a custom role granted `ai.proposals.view_any` by someone who lacks it.
- **Done also means:**
  - FEATURES.md: one paragraph in `### Organizations` naming the role routes and actions.
  - Wiki: `wiki/domains/authorization.md` (section "Custom roles": no escalation, protected roles, rename rewrites invitations; `code_refs` add the three actions and the controller).
  - Agent docs: `.ai/rules/policies.md` rule "a role editor grants only permissions they hold"; `.ai/skills/org-access/SKILL.md` names the escalation test.
  - Frontend: `resources/js/pages/organization-role/index.tsx`, `resources/js/pages/organization-role/edit.tsx` (permission checklist grouped by `PermissionCatalog` group); settings nav entry "Roles"; `lang/{en,nl}/ui.php` key `organization_roles`; generated types and Wayfinder.

---

### Wave 2

#### B06: Plan catalog and the Pennant plan layer (item 2)
- **Command:** `vendor/bin/pest tests/Unit/Billing/PlanCatalogTest.php tests/Feature/Billing/PlanFeatureResolutionTest.php tests/Feature/FeatureFlagTest.php tests/Feature/RateTierTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php tests/Feature/Docs/NestedAgentContextTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** B01. **Rules:** app, platform-ops.
- **Owns:** `config/billing.php` (`enabled` = Stripe secret present; `default_plan` = `free`, the free plan every organization without a subscription is on (default D1); `exempt_personal` = true; `plans` keyed by plan key: `name`, `stripe_prices` (monthly/yearly ids from env), `included_seats`, `max_seats` (null = unlimited), `features` (map of feature name to bool), `api_rate_tier`); `app/Billing/Plan.php` (value object), `app/Billing/PlanCatalog.php` (`all()`, `find(string)`, `forPrice(string)`), `app/Billing/CurrentPlan.php` (`for(Organization): Plan`: active or trialing or grace subscription's price → plan, else `default_plan`; cached 60 s under `$organization->cacheKey('plan')`, forgotten by the webhook listener in B08).
- **Shared:** `app/Enums/KnownFeatures.php::enabledFor`: resolution order **override → plan → config default**; `AppServiceProvider.php:199-202` `API_RATE_TIER` define reads the plan's tier, falling back to `api.rate_tiers.default`.
- **Behaviour:** with billing disabled every organization is on `default_plan`, whose features equal today's config defaults, so `FeatureFlagTest` and `RateTierTest` stay green unchanged. An unknown price id maps to `default_plan` and logs a warning (price id only).
- **Tests:** catalog validation (every plan names known features and tiers), resolution order with and without an override, unknown price.
- **Done also means:**
  - FEATURES.md: one paragraph in `### Feature flags` (resolution order override → plan → default; `config/billing.php`).
  - Wiki: `wiki/domains/feature-flags.md` (resolution order; `code_refs` add `app/Billing/CurrentPlan.php`); new `wiki/domains/billing-plans.md` (catalog shape, free default plan, personal organizations exempt; `code_refs` = `config/billing.php`, `app/Billing/Plan.php`, `app/Billing/PlanCatalog.php`, `app/Billing/CurrentPlan.php`).
  - Agent docs: new `.ai/rules/billing.md` (plans live in `config/billing.php`; features resolve through `KnownFeatures`; never read `subscriptions` directly for a plan); `.ai/rules/index.md` row `app/Billing/**, config/billing.php, app/Models/Subscription*.php`; `php artisan agents:context`.
  - Frontend: none.

#### B08: Billing core: organization as billable, Stripe webhook, audit (item 1). Attack-review.
- **Command:** `vendor/bin/pest tests/Feature/Billing/StripeWebhookTest.php tests/Feature/Billing/BillingAuditTest.php tests/Feature/Billing/BillingDisabledTest.php tests/Feature/ZeroKeyBootTest.php tests/Feature/Console/InstallWizardPruneTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php tests/Feature/Docs/GuidelinesAreCurrentTest.php tests/Feature/Docs/NestedAgentContextTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** high. **Depends on:** B01 (B06 only through the frozen cache key `$organization->cacheKey('plan')`, which B08 forgets by name). **Skills:** platform-ops, attack-review. **Rules:** app, bootstrap, platform-ops, http-routes.
- **Owns:** `Organization` uses `Laravel\Cashier\Billable` (`stripeEmail()` = owner email, `stripeName()` = organization name); `app/Billing/BillingGateway.php` contract (`checkoutUrl`, `portalUrl`, `updateQuantity`, `cancelNow`, `cancelAtPeriodEnd`), `CashierBillingGateway`, `tests/Support/FakeBillingGateway.php`; `app/Http/Controllers/StripeWebhookController.php` (extends Cashier's `WebhookController`); `app/Listeners/RecordBillingEvent.php` on Cashier's `WebhookHandled`; `config/install.php` layer `billing` (B08 creates it with its own files; every later billing task, B06 B09 B14 B15 B16 and B01's billing files, appends its own `delete`/`edit` entries in the same change, so `InstallWizardPruneTest` passes in wave V).
- **Shared:** `routes/web.php` `POST stripe/webhook` (name `billing.webhook`, outside auth and organization middleware); `bootstrap/app.php` `validateCsrfTokens(except: ['stripe/webhook'])` (Laravel 13 API not checked; the worker runs `search-docs` first); `AppServiceProvider` `Cashier::useCustomerModel(Organization::class)`, `useSubscriptionModel`, `useSubscriptionItemModel`, gateway binding.
- **Behaviour:**
  - With `STRIPE_WEBHOOK_SECRET` blank the webhook route is 404. Cashier only verifies the signature when the secret is set (`WebhookController::__construct`, `if (config('cashier.webhook.secret'))`, read raw at v16.12.0), so an unsigned route must never exist.
  - Signature verified with tolerance from config; replayed event ids (Stripe `id`) are ignored by a 24 h cache record under a fixed key `stripe-event:<id>` with a finite expiry.
  - Customer → organization lookup runs in `RowSecurity::bypass` + `withoutOrganizationScope`; then the handler runs inside `OrganizationContext::runAs($organization)` so scoped writes and RLS see the right organization. Archived (soft-deleted) organizations are found with `withTrashed`.
  - Each handled event (subscription created/updated/deleted, invoice payment failed/succeeded) writes one activity entry on the organization (event type, Stripe price id, status, quantity; never card data, never the payload) and forgets the `CurrentPlan` cache.
  - `ArchiveOrganization` → `cancelAtPeriodEnd`; `PurgeArchivedOrganizationsCommand` → `cancelNow` before force delete (through the gateway, queued after commit). Both files were edited by B04 in wave 1; B08 adds one call each after B04's recount dispatch. `RestoreOrganization` → `resume` when the subscription is still on its grace period.
  - Billing disabled: `ZeroKeyBootTest` green, no Stripe call anywhere.
- **Attack-review focus:** unsigned/forged webhook, replay, event for a customer of another organization, payload logging, CSRF exception scope.
- **Done also means:**
  - FEATURES.md: one paragraph under `## Platform` (organization is the billable, the webhook route name, the `billing` install layer). B09 moves it under the new `### Billing` heading.
  - Wiki: new `wiki/operations/ops-billing.md` (keys, webhook, audit entries, archive/purge/restore behaviour, offline testing; `code_refs` = gateway contract and adapters, webhook controller, listener); `wiki/operations/setup.md` (Stripe env vars, all optional).
  - SECURITY.md: section "Stripe webhooks" (signature required, route absent without a secret, replay window). README.md: one bullet for billing in the features list.
  - Agent docs: `.ai/rules/billing.md` gains "never log a Stripe key, payload or card data; the webhook route exists only with a secret"; new `.ai/guidelines/billing.blade.php` (two lines pointing at the rule and skill, scoped to `app/Billing/**`); new skill pack `.ai/skills/billing/SKILL.md` (add a plan, fake the gateway, test a webhook). Then `php artisan boost:install --guidelines --skills --no-interaction` and `php artisan agents:context`, both **outside the sandbox** (`.claude/skills` is write-denied inside); if the worker cannot, it says so and the integrator runs them before the deciding command.
  - Frontend: none (B09 owns the page).

#### B10: Custom-domain resolver (item 7). Attack-review.
- **Command:** `vendor/bin/pest tests/Feature/DomainOrganizationResolverTest.php tests/Unit/Support/HostClassifierTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** high. **Depends on:** B02, B03. **Skills:** org-access, attack-review. **Rules:** app, bootstrap.
- **Owns:** `app/Auth/Resolvers/DomainOrganizationResolver.php`; `wiki` note deferred to V (TLS and DNS are host-side: CNAME to the app host, certificate via the host's on-demand TLS, e.g. Caddy `ask` endpoint or Forge/Cloud custom domains).
- **Shared:** `AppServiceProvider.php:68-70` map entry `'domain' => DomainOrganizationResolver::class`; `config/organizations.php` resolver docblock lists "domain".
- **Behaviour:**
  - `HostClassifier` says `CustomDomain` → look up a **verified** `purpose = host` row (bypass, cached 60 s per host under a fixed key `org-host:<sha1(host)>`), then the same membership check as the subdomain resolver. `OrganizationSubdomain` → delegate to `SubdomainOrganizationResolver`. `Apex` → delegate to `SessionOrganizationResolver`. So "domain" mode is a superset.
  - An unverified or lost-verification host resolves to nothing (fail closed). Losing verification forgets the cache entry.
  - A host that maps to an organization the user does not belong to resolves to null, never to another of the user's organizations.
  - Sign-in on a custom host redirects to the main host (default D5): guest routes (`login`, `register`, passkeys, social callbacks, password reset) on a `CustomDomain` host 302 to the same path on the apex, then back via an `intended` URL limited to verified hosts. App pages on the custom host need a session there, so they too redirect to the organization's subdomain or apex equivalent; the custom host is a branded entry point. No trusted-hosts change is needed. Plus an `ask` endpoint `GET /.well-known/starter-domain-check?domain=` (200 for a verified host, 404 otherwise, rate-limited) for on-demand TLS.
- **Attack-review focus:** Host header spoofing (trusted hosts/proxies), cache poisoning across hosts, the TLS ask endpoint as an enumeration oracle (it only confirms what DNS already shows).
- **Done also means:**
  - FEATURES.md: one paragraph in `### Multi-tenancy` (the `domain` resolver, the TLS ask route name).
  - Wiki: `wiki/domains/organization-resolvers.md` (section "Domain resolver"; `code_refs` add the resolver); new `wiki/operations/custom-domains.md` (CNAME, host-side TLS with an on-demand ask endpoint, sign-in redirects to the main host, what is not tested); `wiki/operations/hosting.md` (link and the `SESSION_DOMAIN` note).
  - SECURITY.md: "Custom domains" (Host header trust, verification loss stops resolution).
  - Agent docs: `.ai/rules/domains.md` gains "a custom host never serves sign-in; it redirects to the apex".
  - Frontend: `resources/js/pages/organization-domain/index.tsx` shows the CNAME target for `purpose = host` rows; `lang/{en,nl}/ui.php` keys under `organization_domains.host`.

#### B11: Email-domain join and access requests (item 3). Attack-review.
- **Command:** `vendor/bin/pest tests/Feature/DomainJoinSignupModeTest.php tests/Feature/SignupModeTest.php tests/Feature/DomainJoinTest.php tests/Feature/AccessRequestTest.php tests/Unit/Models/OrganizationAccessRequestTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** high. **Depends on:** B03, B04. **Skills:** org-access, ux-kit, attack-review. **Rules:** app, actions, database, policies, http-routes, ux.
- **Owns:** migration 5.6; `app/Models/OrganizationAccessRequest.php` + factory; `app/Enums/AccessRequestStatus.php`; `app/Actions/DiscoverJoinableOrganizations.php`, `JoinOrganizationByDomain.php`, `RequestOrganizationAccess.php`, `DecideAccessRequest.php`, `WithdrawAccessRequest.php`; `JoinableOrganizationController` (for the user), `OrganizationAccessRequestController` (approval screen, index/update); `resources/js/pages/organizations/join.tsx`, `resources/js/pages/settings/access-requests.tsx`; notifications to approvers and to the requester.
- **Shared:** `routes/web.php` (user-level `organizations/join` GET/POST; settings `settings/access-requests` GET, `settings/access-requests/{request}` PATCH); settings nav; `lang` keys `domain_join`, `access_requests`; domain settings page gains `join_mode`/`join_role` fields (B03's page, edited here: B11 merges after B03).
- **Behaviour:**
  - **Signup modes (owner default):** a verified email domain never lets anyone register. In `invite_only` and `waitlist` modes domain join is offered only to users who already have an account; a person without one gets the normal registration refusal from `AssertRegistrationAllowed` and no hint that the domain is joinable. In `open` mode a new user registers through `CreateUser` first and then sees joinable organizations. No route, action or query parameter lets a domain match feed `AssertRegistrationAllowed`.
  - Only a user with a **verified email** whose domain exactly equals a verified `purpose = email` row with `join_mode` set sees that organization. Subdomains of the email domain do not match.
  - `auto`: join through `AddOrganizationMember` with `join_role` (or the organization default role). `request`: creates a pending request (one per user and organization); approvers with `members.invite` approve or reject; approval goes through `AddOrganizationMember`, so seat limits apply in both paths.
  - A suspended membership is never re-activated by a domain join (reactivation stays a manager action).
  - Discovery reveals only organization name and logo, never member counts.
  - Every join, request and decision writes an activity entry.
- **Signup-mode tests** (`tests/Feature/DomainJoinSignupModeTest.php`, dataset over `SignupMode::cases()`): for each mode, a new person with a matching verified domain is refused registration in invite_only and waitlist (same message as any refusal) and admitted only in open; an existing user with a matching domain can auto-join and request access in every mode; social sign-in of a new person with a matching domain follows the same rule.
- **Attack-review focus:** unverified email joining, case/IDN tricks in the email domain, discovery as enumeration, approving a withdrawn request, self-approval, a domain match used to bypass invite_only or waitlist registration.
- **Done also means:**
  - FEATURES.md: one paragraph in `### Organizations` naming the join and approval routes and actions.
  - Wiki: new `wiki/domains/organization-domain-join.md` (auto vs request, verified email required, seat guard applies; `code_refs` = the five actions, two controllers, model); `wiki/domains/organization-membership-lifecycle.md` link.
  - Agent docs: `.ai/skills/org-access/SKILL.md` (domain join goes through `AddOrganizationMember`).
  - Frontend: `resources/js/pages/organization-join/index.tsx` (joinable organizations for the signed-in user), `resources/js/pages/organization-access-request/index.tsx` (approval screen on the list kit), join-mode fields on `resources/js/pages/organization-domain/index.tsx`; settings nav entry "Access requests"; a "Join your team" link in `resources/js/components/app-sidebar.tsx` org switcher when one is joinable; `lang/{en,nl}/ui.php` keys `domain_join`, `access_requests`; notification strings in the same files; generated types and Wayfinder.

#### B12: Write API on organization invitations (item 4). Attack-review.
- **Command:** `vendor/bin/pest tests/Feature/Api/InvitationWriteApiTest.php tests/Feature/ApiErrorTest.php tests/Feature/ApiTokenScopeTest.php tests/Feature/ApiResourceTest.php tests/Unit/Support/ResourceQueryTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php tests/Feature/Docs/GuidelinesAreCurrentTest.php tests/Feature/Docs/NestedAgentContextTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** high. **Depends on:** B04, B07. **Skills:** platform-ops, resource-spine, attack-review. **Rules:** platform-ops, app, http-routes, resources.
- **Owns:** `app/Resources/WritableResource.php` (interface: `store`, `update`, `destroy` via actions, `storeRules`, `updateRules`); `OrganizationInvitationResource` implements it (store → `CreateOrganizationInvitation`, update → role change on a pending invitation via a new `UpdateOrganizationInvitationRole` action, destroy → `RevokeOrganizationInvitation`); `app/Http/Controllers/Api/ResourceWriteController.php`; `app/Support/ResourceQuery.php` gains `include` (allowlisted per resource through a new `includes(): list<string>` on `ResourceContract`, encoded in both `fromRequest` and `toQueryParameters`), default D3.
- **Shared:** `routes/api.php` `POST {resource}`, `PATCH {resource}/{id}`, `DELETE {resource}/{id}` with `EnforceIdempotencyKey`; the docblock at `routes/api.php:13-18` rewritten; `ApiAbilities::all()` adds `write:<key>` for resources implementing `WritableResource`; `.ai/rules/platform-ops.md:37-41` rewritten ("registry-driven; writes only for `WritableResource`"); `tests/Feature/ApiErrorTest.php:72-77` narrows to resources that are not writable and to `PUT`.
- **Behaviour:** unknown key 404; non-writable resource 405; missing `write:` ability 403 (after 404 checks, same order as reads); foreign id 404; policy checked on the token's user (both gates); validation 422 in the existing JSON error shape; seat guard refusal 422 with a stable error code; responses are the resource's Data class; audit entries carry `via: api` and the token id (never the token).
- **Attack-review focus:** mass assignment, ability confusion (`read:` vs `write:`), idempotency-key cross-token replay, network policy and rate tier still applied, role escalation by inviting with a role above the token user's.
- **Done also means:**
  - FEATURES.md: the existing `/api/v1` paragraph in `## Platform` is edited to say writes exist for registered writable resources (invitations first) and `include` exists; new route names named.
  - Wiki: `wiki/operations/ops-read-api.md` (now links writes, `include`); `wiki/operations/ops-write-api.md` (writes, abilities, error codes; `code_refs` add `ResourceWriteController`, `WritableResource`); `wiki/domains/resources.md` (`WritableResource`); `wiki/domains/ux-list-kit.md` (`include`).
  - Agent docs: `.ai/rules/platform-ops.md:37-41` rewritten; `.ai/guidelines/platform-ops.blade.php` line "The read API is registry-driven and read-only ... no write endpoint" rewritten; `.ai/rules/ux.md` (`include` goes in both `fromRequest` and `toQueryParameters`); `.ai/skills/platform-ops/SKILL.md` and `.ai/skills/resource-spine/SKILL.md` (how a resource becomes writable). Then the boost regenerate and `agents:context`, outside the sandbox, as in B08.
  - Frontend: `resources/js/pages/organization/api-tokens.tsx` lists `write:<key>` abilities in their own group; `lang/{en,nl}/ui.php` key `api_tokens.write_abilities`; generated types.

#### B13: Media library through the scan path (item 6)
- **Command:** `vendor/bin/pest tests/Feature/MediaLibraryTest.php tests/Feature/Console/PurgeOrganizationMediaTest.php tests/Feature/MemberAvatarTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** B01. **Skills:** ux-kit. **Rules:** app, actions, ux.
- **Owns:** `app/Actions/AttachScannedMedia.php` (`handle(HasMedia&Model $model, TempUpload $upload, string $collection): Media`: `PromoteTempUpload` first, refuse anything not clean, copy from the temp disk with `addMediaFromStream`, delete the temp file, stamp `organization_id` from the upload), `app/Support/PurgeOrganizationMedia.php`, the first consumer, **member avatars** (default D6): `OrganizationMembership` implements `HasMedia` with a single-file `avatar` collection (per organization, so the fail-closed scope and the organization-scoped `TempUpload` both hold), `MemberAvatarController` (store, destroy) and request.
- **Shared:** `routes/web.php` (`settings/profile/avatar` POST/DELETE); `config/organizations.php` `file_purgers` adds `PurgeOrganizationMedia`; `lang` key `media`.
- **Conversions:** medialibrary's conversion and responsive-image jobs are not `OrganizationAware`, so under the fail-closed `Media` scope a queued conversion finds nothing. B13 registers no conversions and sets `queue_conversions_by_default` false in `config/media-library.php`, with a `Known limit:` comment naming the upgrade path (an `OrganizationAware` subclass of the package job).
- **Behaviour:** a model never receives media except through `AttachScannedMedia`; a convention test asserts no `addMedia(` call outside it (`rg`-based, like the existing convention tests). Media URLs are signed temporary URLs for private disks. Upload of another organization's `TempUpload` id is 404.
- **Tests:** clean promotes, unscanned/infected refused, cross-org temp upload 404, purge removes files, convention test; `MemberAvatarTest` (upload, replace, remove, shown on the members list).
- **Done also means:**
  - FEATURES.md: one paragraph in `### Organizations` (member avatars through the scanned upload path; new routes and `AttachScannedMedia`).
  - Wiki: new `wiki/domains/media-library.md` (only door is `AttachScannedMedia`, no conversions and why, purge; `code_refs` = action, purger, `app/Models/Media.php`, `config/media-library.php`); `wiki/domains/ux-import-and-uploads.md` link.
  - Agent docs: `.ai/rules/ux.md` rule "a model receives media only through `AttachScannedMedia`".
  - Frontend: avatar upload on `resources/js/pages/user-profile/edit.tsx` (for the current organization's membership); avatar shown in `resources/js/components/user-info.tsx` and the members list (`OrganizationMemberResource` column, `resources/js/pages/organization-member/edit.tsx`); `lang/{en,nl}/ui.php` key `member_avatar`; generated types and Wayfinder.

---

### Wave 3

#### B09: Billing settings page, checkout and customer portal (item 1)
- **Command:** `vendor/bin/pest tests/Feature/Billing/BillingPageTest.php tests/Feature/Billing/CheckoutTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** B06, B08. **Skills:** ux-kit. **Rules:** app, http-routes, policies, ux.
- **Owns:** `OrganizationBillingController` (show, checkout, portal); `BillingSummaryData` (plan, status, seats used/included/max, renews or ends at, card brand + last four, `onGracePeriod`, `pastDue`); `resources/js/pages/settings/billing.tsx`.
- **Shared:** `routes/web.php` settings group (`settings/billing` GET, `settings/billing/checkout` POST, `settings/billing/portal` POST); `PermissionCatalog` `billing.manage`; settings nav (hidden when billing disabled); `lang` key `billing`.
- **Behaviour:** both gates (`billing.manage` + organization policy). Checkout and portal return Stripe-hosted URLs from the gateway and redirect (Inertia `location`); `success_url`/`return_url` are fixed named routes, never taken from the request. Plan choice validated against `PlanCatalog`. Personal organizations are exempt (default D1): no billing page, no gate, no seat limit. Billing disabled → 404. Audit entry for checkout started and portal opened.
- **Done also means:**
  - FEATURES.md: creates `### Billing` under `## Platform`, moves B08's paragraph into it and adds its own (routes, `billing.manage`).
  - Features site: `ui.site.section_titles.billing` in `lang/en/ui.php` ("Billing") and `lang/nl/ui.php` ("Facturatie"); `FeaturesPageTest` covers the new page.
  - Wiki: `wiki/operations/ops-billing.md` (settings page, checkout and portal flow; `code_refs` add the controller and Data class); `wiki/features/organizations.md` link.
  - Agent docs: none beyond `.ai/rules/billing.md` line "return URLs are named routes, never request input".
  - Frontend: `resources/js/pages/organization-billing/show.tsx`; settings nav entry "Billing" (hidden when billing is off or the organization is personal); `lang/{en,nl}/ui.php` key `billing`; generated types and Wayfinder.

#### B14: Seat limits and quantity sync (item 2). Attack-review.
- **Command:** `vendor/bin/pest tests/Feature/SignupModeTest.php tests/Feature/Billing/SeatLimitTest.php tests/Feature/Billing/SeatSyncTest.php tests/Feature/Console/SyncSeatsCommandTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php tests/Feature/Docs/CommandsAreDocumentedTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** high. **Depends on:** B04, B06, B08. **Skills:** attack-review. **Rules:** app, actions, cache.
- **Owns:** `app/Billing/PlanSeatGuard.php` (implements `SeatGuard`), `app/Billing/StripeSeatSync.php` (implements `SeatSync`), `app/Console/Commands/SyncSeatsCommand.php` (`billing:sync-seats`), bindings.
- **Shared:** `config/billing.php` `seat_counts` (default D2), `seat_sync_minimum` (default 1); `routes/console.php` daily `billing:sync-seats`; `AppServiceProvider` bindings (replacing B04's defaults when billing is enabled).
- **Behaviour:**
  - Guard: counts active memberships of active users plus pending invitations (default D2), in every signup mode, under `Organization::lockForUpdate()` inside the caller's transaction, refuses with a `SeatLimitReached` validation error when `used + adding > max_seats`.
  - Sync: billed quantity = active memberships of active, non-deleted users (suspended are free, default D2), at least `seat_sync_minimum`; calls `updateQuantity` only when it differs from `subscriptions.quantity`; `ShouldBeUnique` from B04 collapses bursts. No-op without an active subscription.
  - `billing:sync-seats` reconciles every subscribed organization (bypass, chunked), so a missed job self-heals within a day.
  - Proration behaviour comes from config (`billing.prorate`, default true).
- **Signup-mode test:** `SeatLimitTest` has a case per `SignupMode`, including `waitlist`, proving a pending invitation counts toward the limit (the next invite is refused at the limit) even though waitlist registration never admits on an invitation.
- **Attack-review focus:** race between two concurrent invites at the limit, a quantity of 0, a downgrade below current seats (refused in B09 checkout validation; existing members are never removed automatically).
- **Done also means:**
  - FEATURES.md: one paragraph under `### Billing` (seat definition, reconcile); `### Commands` row for `billing:sync-seats`.
  - Wiki: `wiki/operations/ops-billing.md` (section "Seats"); `wiki/domains/organization-membership-lifecycle.md` (which changes bill); `wiki/operations/commands.md` row.
  - Agent docs: `.ai/rules/billing.md` line "seat counts come from `PlanSeatGuard`; never count memberships by hand".
  - Frontend: seats used / limit on `resources/js/pages/organization-invitation/create.tsx` and the billing page; the seat-limit validation message; `lang/{en,nl}/ui.php` key `seats`.

#### B15: Grace and past-due gate (item 1)
- **Command:** `vendor/bin/pest tests/Feature/Billing/BillingGateTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** B06, B08, B12 (it edits `routes/api.php` after B12). **Rules:** app, bootstrap, http-routes.
- **Owns:** `app/Http/Middleware/EnsureOrganizationInGoodStanding.php`; `BillingStanding` enum (`Good | Grace | Restricted`).
- **Shared:** `bootstrap/app.php` alias and append to the organization web group after `ResolveOrganization` (`.ai/rules/bootstrap.md`); also on `routes/api.php` group (B12's file; B15 merges after B12); `HandleInertiaRequests` shares `billing.standing` for a banner; `config/billing.php` `past_due_grace_days` (default 7).
- **Behaviour:** billing disabled, a personal organization, or the free default plan with no subscription (default D1) → Good. `past_due` or `incomplete` within grace → Grace (banner, everything works). Past grace, `unpaid`, or `incomplete_expired` → Restricted: safe methods (GET/HEAD) work, writes return 402 JSON on the API and redirect to `settings/billing` on the web, except billing, sign-out, account and the Stripe webhook. Cancelled at period end → Good until `ends_at`. Platform-admin impersonation is unaffected (read-only already).
- **Done also means:**
  - FEATURES.md: one paragraph under `### Billing` (Good, Grace, Restricted).
  - Wiki: `wiki/operations/ops-billing.md` (section "Payment standing"; `code_refs` add the middleware and enum); `wiki/architecture/resolve-before-routing.md` (middleware order).
  - Agent docs: `.ai/rules/bootstrap.md` line (the standing gate runs after `ResolveOrganization`).
  - Frontend: `resources/js/components/billing-standing-banner.tsx` rendered from the app layout; `lang/{en,nl}/ui.php` key `billing_standing`; shared prop typed in `resources/js/types`.

#### B16: Plan-gated features (item 2)
- **Command:** `vendor/bin/pest tests/Feature/Billing/PlanGateTest.php tests/Feature/FeatureFlagTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json`
- **Effort:** medium. **Depends on:** B05, B06, B10, B11, B12. **Rules:** app, http-routes.
- **Owns:** `KnownFeatures` cases `CustomRoles`, `CustomDomains`, `DomainJoin`, `WriteApi`, `MediaLibrary` (defaults in `config/features.php` = on, so the kit without billing behaves as all-on); gate checks at each entry point (controller `abort_unless(Feature::active(...), 404)` for pages; 403 with error code `plan_feature_unavailable` on the API); `DomainOrganizationResolver` refuses hosts of organizations whose plan lacks `CustomDomains`; role rename also rewrites `organization_domains.join_role` (follow-up from B05).
- **Behaviour:** override still wins over plan (support can grant a feature). Downgrade keeps existing data but blocks creating more (custom roles stay assigned; new ones refused).
- **Done also means:**
  - FEATURES.md: one paragraph in `### Feature flags` naming the new `KnownFeatures` cases.
  - Wiki: `wiki/domains/feature-flags.md` (plan-gated cases); `wiki/domains/billing-plans.md` (what a downgrade keeps).
  - Agent docs: `.ai/rules/billing.md` line "a plan-gated entry point checks `Feature::active`; pages 404, the API returns `plan_feature_unavailable`".
  - Frontend: `resources/js/components/plan-upgrade-notice.tsx` on the roles, domains, access-request and avatar screens when the feature is off; `lang/{en,nl}/ui.php` key `plan_gate`.

## 8. Review gates

- **R1-R3:** one Opus reviewer per wave on the squashed, green wave range; grades each task against its spec, runs the instruments it cites; findings without tool output are dropped.
- **Attack reviews** (`.ai/skills/attack-review`), inside the wave review: B03 domain verification, B05 role builder (R1); B08 billing webhook, B10 custom-domain resolver, B11 domain join, B12 write API (R2); B14 seats (R3).
- **Fixes** go to a fresh Sonnet worker as a written follow-up. The same point failing twice moves that piece to Opus, and the report says so.

## 9. Final verification wave (V)

1. `php artisan migrate` (dev), `bin/check-migrations --strict`, the database-design gap query = 0 rows.
2. `COMPOSER_PROCESS_TIMEOUT=0 composer verify` (includes `--exactly=100.0`, `test:deps` now that all three packages are used).
3. `composer test:a11y` and `vendor/bin/pest tests/Browser --compact` outside the sandbox: billing, domains, access requests, join, roles, media consumer pages.
4. `composer test:sqlite`, `composer test:mutate`, `vendor/bin/pest tests/Feature/Console/InstallWizardPruneTest.php` (the `billing` layer prunes cleanly).
5. `DB_RLS=true vendor/bin/pest tests/Feature/RowSecurityTest.php tests/Unit/Conventions/RowSecurityConventionTest.php` against the non-owner role.
6. Stripe contract test once with a `sk_test_` key (group `stripe`), run by the owner or with the owner's key in `.env`; never in CI without a secret.
7. **Docs completeness check** (pages were written by the tasks; this only checks):
   ```bash
   vendor/bin/pest tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php tests/Feature/Docs --compact --no-coverage
   php artisan wiki:lint && php artisan wiki:audit
   jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json
   jq '.undocumented | length' wiki/_meta/audit.json        # must not exceed the 0b baseline
   # every new app/config/route file is cited by some wiki code_refs
   git diff --name-only --diff-filter=A <wave-1-start>..HEAD -- app config routes | while read -r f; do rg -q -F "$f" wiki || echo "UNDOCUMENTED $f"; done   # prints nothing
   # every new Inertia page is reachable from a route or the nav
   git diff --name-only --diff-filter=A <wave-1-start>..HEAD -- resources/js/pages | sed 's#resources/js/pages/##; s#\.tsx$##' | while read -r pg; do rg -q -F "'$pg'" app || echo "ORPHAN PAGE $pg"; done
   ```
   Then the `## Not included` paragraph and `wiki/decisions/not-included.md`
   are rewritten (billing, write API, media library leave the list), and an
   Opus read-through checks tone across the appended FEATURES.md paragraphs.
8. `bin/recheck-status todo/b2b-gaps.status.json`, Opus review of the whole range, then push.

## 10. Defaults taken (owner may override any)

**`resources/js/pages/welcome.tsx`: no change in this plan.** No task owns or
edits it; billing, domains and roles surface in settings and FEATURES.md, not
on the welcome page.

Set by the owner through the coordinator on 2026-12-21. Specs in section 7 are
written to these; an override changes the named tasks only.

- **D1 Plans:** a free default plan for every organization without a subscription; personal organizations are exempt from billing (no page, no gate, no seat limit). Affects B06, B09, B15.
- **D2 Seats:** a seat is an active member (active membership of an active, non-deleted user). Pending invitations count toward the limit; suspended members are free. Affects B04, B14.
- **D3 Query builder:** `spatie/laravel-query-builder` is skipped; `include` is added to `ResourceQuery`. Affects 1b, 0b, B12.
- **D4 Write API:** organization invitations are the first writable resource (create, change role, revoke). Affects B12.
- **D5 Custom domains:** sign-in redirects to the main host; the custom host is a branded entry point. Affects B10.
- **D7 Domain join and signup modes:** a verified email domain never admits registration in `invite_only` or `waitlist`; domain join is for existing accounts there, and for anyone after normal registration in `open`. Affects B04, B11.
- **D8 Role checks:** grantable capabilities are `PermissionCatalog` permissions, never role names; the owner identity checks stay. Affects B05.
- **D6 Media:** the first consumer is member avatars, attached to `OrganizationMembership` so they stay organization-scoped. Affects B13.

Open questions that block a design: **none** at present.

## 11. Estimates

- **Workers:** 17 Sonnet build workers (1 + 6 + 6 + 4), unchanged by the docs work, which each task now carries; 4 integrator sessions (0b, waves 1-3) plus 1 in wave V (Sonnet); 3 wave reviewers plus 1 final (Opus). About **25 sessions, over 6 in total, so it needs your yes.** Concurrency never above 6.
- **Wall clock:** about 2-2.5 h per wave (setup, build, serial merge, review) × 3, plus 0b about 45 min and wave V about 2 h: **about 10-12 h**, two sittings.
- **Cost (rough, not measured):** Sonnet builds $5-12 × 17 = $85-205 (docs and screens inside each task add roughly 20-30%); integrators $20-35; Opus reviews $40-100. **About $145-340.** The budget brake still applies.
- **Biggest risks:**
  1. **Cashier on a UUID, soft-deleted, organization billable** under fail-closed scoping and RLS: webhook lookups must bypass both, and Cashier internals that query `subscriptions` outside `runAs` will see nothing when `ORGANIZATIONS_STRICT`/`DB_RLS` are on. B08 tests run with strict on.
  2. **Seat races and Stripe drift:** the lock in B14 plus the daily reconcile bound it; quantity updates are best-effort and retried.
  3. **Custom domains** depend on host-side TLS the kit cannot test; D5 keeps sign-in off custom hosts.
  4. **Merge friction** on `routes/web.php`, `AppServiceProvider` and B04's ten call-site files; B04 owns those files alone and merges early in wave 1.
