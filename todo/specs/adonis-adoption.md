---
type: plan
status: approved
tags: [adoption, roadmap]
relatedTo: [todo/adonis-adoption.status.json]
---

# Plan: adopt 20 features from the AdonisJS reference

## 1. Summary

The owner has approved 20 features: A1-A8 and M1-M12. They become **21 build
tasks in 4 build waves** (6, 6, 5 and 4 workers), followed by one **final
verification wave (V)**. Every build task goes to a Sonnet worker in its own git
worktree, with its own Postgres databases. A single integrator then folds each
finished branch into `main` in a fixed order. Opus does the planning (this file),
one review per wave, and the attack reviews.

Nothing is built until Wave 0 closes. Wave 0 is owner work and takes no workers:

1. Approve the schema design in section 5 with one yes. Then commit this plan
   file and `todo/adonis-adoption.status.json`, or no worktree contains its spec.
   (The site/docs work this step used to ask for landed in `a60ec91` and
   `476969c`.)
2. Answer the open questions in section 10. Q1 and Q2 change a design.
3. Approve the worker count (section 11). It is over 6 in total.

Section 1a lists what already exists and is reused, so nothing that `main`
already holds is rebuilt.

## 1a. Already done — reused

Checked against `main` at `476969c` on 2026-12-20. A task builds only what this
table does not name.

| Task | Already on `main` | What the task reuses instead of building |
| --- | --- | --- |
| T20 M9 | `app/Http/Controllers/DocController.php` (show renders a page), `app/Actions/LoadDocPages.php`, `app/Actions/RewriteDocLinks.php`, `app/Actions/RenderMarkdown.php`, `app/Actions/GroupDocPages.php`, `resources/js/pages/docs/show.tsx` (prose styling), the `docs.show` route, `tests/Feature/DocsRenderTest.php` | The drawer reads the **public developer docs** at `/docs`, through the same load → rewrite links → render path that `DocController::show` uses. There is no new content source, renderer or link rewriter. Its own config file is dropped; the map goes in `config/site.php`. Q3 is answered and removed. |
| T22 M12 | `tests/Feature/FeaturesPathsTest.php`. It resolves backticked repo paths (including globs) and `app:` commands, but only for `FEATURES.md`. `bin/feature-inventory`. | **Shrunk.** T22 moves the path and command resolution into one shared helper and points it at `.ai/rules/**` and `.ai/skills/**`. It widens the command check to every artisan name and to composer scripts. It does not write a second resolver. |
| Every task | `tests/Feature/FeaturesCoverageTest.php` plus `tests/Fixtures/features-allowlist.json`. Every route name, every `app/Actions/*` class, every `app:` command, every MCP or AI tool, every flag and every `config/*.php` file must be named in `FEATURES.md` or allowlisted. | Each task describes its own routes, actions and config in `FEATURES.md` (section 3a). Feature pages and cards are generated from `FEATURES.md` headings (`app/Actions/LoadFeatureSections.php`, `resources/js/pages/features/*`, `resources/js/components/feature-card.tsx`). So **no** task touches a feature card, a features page or a features registry. |
| T02 A1 | Slug uniqueness with `withTrashed` (`app/Actions/CreateOrganization.php:61`); slug regex and unique rule (`app/Http/Requests/UpdateOrganizationRequest.php`) | Adds only the reserved check. The reserved list is derived from the registered route names. That now includes `features`, `docs`, `blog` and `changelog` from `a60ec91`, so no list is hand-kept. |
| T05 A5 | `app/Actions/AssertNotLastActiveOwner.php`, `RemoveOrganizationMembership`, `UpdateOrganizationMembershipRole` | Leave and transfer call these. There is no new owner guard. |
| T09 A6 | `StartImpersonation`, `StopImpersonation`, `ReadOnlyWhileImpersonating`, `ForbiddenDuringImpersonation`, `impersonation:end-stale`, `ImpersonationLog` | It adds the grant check and the link column only. |
| T10/T11 A7 | `SoftDeletes` on `Organization`; `organization.delete` permission | Archive is the existing soft delete. There is no new archive column or permission. |
| T12 M1 | `CreateUser` is the single user-creation chokepoint (`UserController@store`, `LinkSocialAccount`); `ProtectPublicForm` (`friction`); pending invitations (`organization_invitations`) | The registration gate wraps `CreateUser`. The waitlist form reuses `friction`. `invite_only` reads the existing invitations. |
| T13 A4+M2 | `EnforceQuota`, `AiQuota`, `AiAvailability`, `DebitAiCredits`, `AiCreditLedgerEntry::post()` | It extends these. The ledger is untouched. |
| T14 M3 | `App\Models\Activity`, `audit:prune`, `RecordModelActivity`; `DeleteAccount` anonymises causers | It extends `Activity` and the prune command. |
| T15 M4 | `app/Jobs/BuildGdprExport.php` (zip on the local disk), the signed download on `gdpr-export.download` (`GdprController`), `config/gdpr.php` window | The same zip, signed URL and expiry pattern, with an organization scope. |
| T17 M6 | `AiConfirmTokenResource` (searchable, sortable, columns), `AiConfirmTokenPolicy`, `ListsResources`, `POST ai/confirm/{token}`, `AiProposalController@store` | Adds `index` and `show` only. |
| T18 M7 | `TempUpload`, `ScanTempUpload`, `PromoteTempUpload`, `FileScanner` bindings | The upload path is reused end to end. |
| T19 M8 | `StarterAiServer` and the tools; `EnsureTokenMatchesOrganization`, `LogApiRequest`, `ApplyRateTier`, `ApiAbilities` | Same token pipeline as `/api/v1`. |
| T03, T04, T06, T07, T16, T21, T01 | none found (`rg` for webhook-id, uncompromised, bidi or zero-width, hex or duration convention, rls or set_config, DemoSeeder, platform_settings: no hits outside this plan) | Built as specified. |

The reference implementation is `/tmp/claude-501/adonis.540H/repo`, triaged in
`/tmp/claude-501/adonis.540H/out/*.json`. Workers read it for ideas about
behaviour only. They never copy code from it and never run anything from it.

## 2. Test strategy (the owner can veto this)

The owner asked to move tests to the end. This plan moves the **slow** work to
the end. It does not move a task's own tests there:

- **Inside each build task (cannot move):** the worker writes the feature and
  unit tests for its own behaviour, in the same change. Its done-check is the
  exact targeted command in its spec, a `vendor/bin/pest <files> --compact
  --no-coverage` run that takes seconds. It also runs one targeted
  `XDEBUG_MODE=coverage vendor/bin/pest <files> --coverage --compact` and
  confirms that every file it owns shows 100%.

  It then runs the FEATURES.md gate once:
  `vendor/bin/pest tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php --compact --no-coverage`
  (section 3a).

  Three things make all of this unmovable:
  - The repo rule says done is decided by a test.
  - `.githooks/pre-commit` runs phpstan, tsc and the mirrored tests on every
    commit.
  - `--exactly=100.0` coverage is the most likely late failure, and a gap that
    turns up in wave V means reopening a worktree that has already gone.
- **Per wave (cheap, recommended, can be vetoed):** after the merges the
  integrator runs one `composer test:fast` (parallel, no coverage, about
  2-3 min). It catches cross-task breakage while the authors' context still
  exists. Drop it and the first cross-task check happens in wave V.
- **Moved to wave V:** these are the slow gates. Every one of them runs once,
  on the merged tree:
  - full `COMPOSER_PROCESS_TIMEOUT=0 composer verify`, which covers lint,
    phpstan, strict phpstan, type coverage, the suite at 100% coverage, dead
    code, deps, wiki and audit
  - browser and accessibility tests (`composer test:a11y` and `tests/Browser`),
    run outside the macOS sandbox
  - `composer test:sqlite`
  - `composer test:mutate`
  - `bin/check-migrations --strict`
  - `InstallWizardPruneTest`
  - wiki pages, `FEATURES.md` and a status recheck across all plans

**Contract skill.** Each task spec below is written as frozen criteria with a
runnable check, and the planning-level deepen pass was done while writing this
plan. Workers copy their spec into `.work/contract.md` and skip a second
auditor. The Opus wave review grades each diff against those criteria. This is
a deviation from "run deepen and contract per task", made to save cost. The
owner can veto it.

## 3. Shared-file strategy: one worktree per worker, one integrator, a fixed merge order

**Choice:** each worker gets a worktree. One integrator squash-merges onto
`main` in a fixed order. **Why:** a linked worktree gets its own
`testing_<slug>` database (`tests/bootstrap.php`, `bin/worktree-setup`).
Without that, the "one pest process at a time" constraint serialises every
worker. A shared checkout would also share the git index and let pre-commit's
whole-project phpstan see other workers' half-finished edits.

This deviates from the "work on main, no branches" memory. The branches are
local and short-lived, are never pushed, and are deleted after the squash.
`main` receives exactly one `feat` commit per task. The owner can veto this.
The only alternative is a shared tree with `DB_DATABASE=testing_wN` per worker,
which still shares the index, the TIA cache and phpstan's view of the tree.

### Mechanics

- **Create the worktrees.** The integrator runs `git worktree add
  ../starter-wN-<task> -b adopt/<task>` **outside the sandbox**, because
  `.git/worktrees` is read-only inside it. `.githooks/post-checkout` then runs
  `bin/worktree-setup` (copy `.env`, composer, bun, migrate both databases,
  build), which takes about 3-5 min per worktree. Herd `workspaces create` is
  an equivalent route.
- **Shared-file edits are made by the worker,** in its own worktree, because
  its done-check needs its own routes, strings and permissions. Each edit goes
  at the anchor its spec names:
  - a top-level key in `lang/*/ui.php` named after the task
  - a commented block inside the right middleware group in `routes/web.php`
  - one `PermissionDefinition` appended to `PermissionCatalog`
  - one line in `config/conventions.php`
- **List-shaped hotspots merge as unions.** Before Wave 1 the integrator writes
  local-only `.git/info/attributes` (never committed):
  ```
  lang/*/ui.php merge=union
  config/conventions.php merge=union
  config/install.php merge=union
  app/Support/PermissionCatalog.php merge=union
  routes/console.php merge=union
  FEATURES.md merge=union
  config/organizations.php merge=union
  ```
  After every merge the integrator runs `php -l` on those files and the
  merged task's targeted command. Union fails only when two tasks change the
  *same* lines, and the anchors rule that out.
- **Generated files are never hand-merged.**
  - `resources/js/types/generated.d.ts` and
    `typescript-transformer-manifest.json`: on a conflict take either side,
    then run `composer typescript:generate`.
  - Wayfinder output (`resources/js/actions`, `routes`, `wayfinder`) is
    git-ignored. Rebuild it with `php artisan wayfinder:generate` before tsc.
  - `AGENTS.md` and `.claude/skills` are regenerated by the integrator outside
    the sandbox (`php artisan boost:install --guidelines --skills
    --no-interaction`), and only if a task changed `.ai/guidelines` or
    `.ai/skills`. No task here plans to. M8 and A2 edit `.ai/rules/*.md`
    only, and the index is unchanged, so `agents:context` is not needed.
- **Migrations carry pre-assigned timestamps** (section 5), so their order is
  fixed whatever the merge order. Every column added to an existing table goes
  in a **new** `add_` migration. No existing migration is edited. That avoids
  `migrate:fresh` on the `starter` dev database. The memory note does not
  cover that command, and it needs the owner's yes.
- **Integrator loop, per finished worker, in the wave's merge order:**
  1. `git merge --squash adopt/<task>`
  2. Resolve any conflicts and regenerate the generated files.
  3. `php artisan migrate` on the dev database, which adds tables and is
     non-destructive.
  4. Run the task's targeted command.
  5. `bin/recheck-status todo/adonis-adoption.status.json`, which flips that
     task's phase by running its command. A status is never edited by hand.
  6. `git commit -m "feat(<scope>): …"`. The staged status file satisfies
     `.githooks/commit-msg`. Pre-commit runs phpstan, tsc and the mirrored
     tests on `testing`, and that is serialised because the integrator is the
     only committer on `main`.
  7. `git worktree remove` and `git branch -D` (outside the sandbox). The
     `starter_<slug>` and `testing_<slug>` databases have to be dropped by hand
     (`bin/worktree-setup` names this as a known limit).
- **Integrator tier:** a Sonnet session, medium effort, one per wave. The
  integrator is a worker, not an orchestrator: it merges, regenerates and
  commits, and does not fan out.

### Hotspot ownership

"(u)" means a union-merged list file.

| Shared file | Tasks that edit it (wave) |
| --- | --- |
| `routes/web.php` | T01(1) T05(1) T09(2) T10(2) T11(2) T12(2) T15(3) T17(3) T18(3) T20(3) |
| `routes/api.php` | T10(2) |
| `routes/ai.php` | T19(3) |
| `routes/console.php` (u) | T14(1) T13(2) T11(2) T15(3) |
| `bootstrap/app.php` | T10(2), then T09(2). Merge T10 first: it adds the network middleware and the trusted proxies |
| `app/Providers/AppServiceProvider.php` | T04(1) |
| `app/Http/Middleware/HandleInertiaRequests.php` | T13(2) (AI availability prop), T20(3) (help topic) |
| `lang/{en,nl}/ui.php` (u) | each UI task, under its own top-level key |
| `app/Support/PermissionCatalog.php` (u) | T09 `support-access.manage`, T15 `organization.export` |
| `app/Enums/KnownFeatures.php` | none. The kill switch is a platform setting, not a Pennant flag (Pennant's store is `array`, `config/pennant.php:13`) |
| `config/conventions.php` (u) | T01 T09 T12 T13 T14 T15 (one `non_resource_models` line each), T22 (exceptions) |
| `config/install.php` (u) | T13 T17 T19 (AI-layer files outside `app/Ai` join the `ai` prune layer) |
| `config/organizations.php` | T02(1), T10(2), T11(2). The keys are distinct |
| `app/Models/Organization.php` | T10(2), T18(3) |
| `app/Data/OrganizationData.php` | T18(3) |
| `resources/js/pages/organization/edit.tsx` | T11(2) (danger zone), T18(3) (logo) |
| `resources/js/layouts/settings/layout.tsx` (settings nav) | T09 T10 (2), T15 T17 (3) |
| `resources/js/components/app-sidebar*.tsx` | T20(3) |
| admin nav: `resources/js/pages/admin/*`, `app/Admin/AdminResources.php` | T01(1), T12(2) |
| `app/Ai/Middleware/RecordAudit.php` | T13(2), T17(3) |
| `app/Mcp/Concerns/ResolvesMember.php` | T19(3) |
| `database/seeders/DatabaseSeeder.php` | none. T21 adds `DemoSeeder` as its own class |
| `.ai/rules/*.md` | T03 (`platform-ops.md`, webhook header line), T19 (`ai.md`) |
| `FEATURES.md` (u) | every task, one paragraph in its assigned section (3a) |
| `config/site.php` | T20 (`help_topics` key) |
| `tests/Pest.php` | T22 only (moves the path helper out of `FeaturesPathsTest`) |
| `tests/Fixtures/features-allowlist.json` | only for an endpoint with no screen, with a reason |
| `wiki/`, `todo/*.status.json` | wave V only. Workers touch neither; the integrator owns this status file |

### 3a. FEATURES.md: each task writes its own lines

`tests/Feature/FeaturesCoverageTest.php` fails unless `FEATURES.md` names every
route name, `app/Actions/*` class, `app:` command, MCP or AI tool, flag and
`config/*.php` file. Every task adds some of these. So:

- **Who writes:** the worker, in the same change as the code. The description
  needs the author's context, and writing it later would mean rebuilding that
  context.
- **Where:** one paragraph, appended at the end of the section assigned below.
  The paragraph says what the feature does and names each new route, action
  and config file in a sentence, which is the style `476969c` set. Workers do
  not add new `##` or `###` headings. A heading creates a public feature page
  (`LoadFeatureSections`) and needs a `ui.site.section_titles` translation, so
  headings are a wave V decision.
- **No allowlist entries,** except an endpoint with no screen. Any entry
  carries a reason of at least 15 characters.
- **Merging:** `FEATURES.md` is in the union list. Tasks only append
  paragraphs, so union keeps both sides when two tasks append to the same
  section. The integrator re-runs the three Features tests after each merge.
- **Status commands stay feature-specific.** The FEATURES.md gate is part of
  every done-check, but it is not in any status command. One task's missing
  sentence then cannot turn another task's status red.

| Section of FEATURES.md | Tasks |
| --- | --- |
| `### Authentication` | T04, T12 |
| `### Organizations` | T02, T05, T09, T10, T11, T15, T18 |
| `## Platform` | T01, T03, T14 |
| `### Interface` | T20 |
| `### AI layer` | T13, T17, T19 |
| `### Multi-tenancy` | T16 |
| `### Convention guards` | T06, T07, T22 |
| `### Commands` (the table) | T11, T13, T14, T15 commands (a row each; not `app:`-prefixed, so it is description, not gate) |
| `### Tooling` | T21 |

## 4. Per-task rules every worker loads

Every worker loads the following, plus the skills its spec names:

- `AGENTS.md`
- `.ai/rules/index.md`, plus every rule file whose glob matches a file it touches
- `.ai/skills/testing-gates`
- `.ai/skills/org-access` for anything organization-owned
- `.ai/skills/database-design` for any migration. The approved text in
  section 5 is the design: build exactly that, and nothing else, without a
  fresh yes.

Every worker also works to these standing rules:

- **Commits:** commit on the worker branch; the integrator squashes.
  - Use a `feat(<scope>)` subject with a `Todo: none` trailer, because the
    status file belongs to the integrator. Without the trailer,
    `.githooks/commit-msg` refuses a feat that touches `app/` with no status
    file.
  - A commit that weakens or edits a gate (`bin/tamper-guard`, exceptions in
    `config/conventions.php`) carries its own `Gate-Change: <reason>`
    trailer. T06, T07 and T22 will need one.
- **Task ids:** T01-T22 with no T08. The gap is deliberate, and the ids are
  stable keys in the status file.
- **Rule checks:**
  - Every policy checks both gates.
  - Every new model gets a factory, plus a resource adapter or a
    `non_resource_models` reason.
  - Every new permission goes in the catalog.
  - Cache keys use `$organization->cacheKey()` and finite TTLs.
  - Strings go in `lang/en` **and** `lang/nl`.
  - No hex colours and no duration literals in TS/TSX.
  - Wayfinder helpers, never literal URLs.
  - Every Inertia payload is a `#[TypeScript]` Data class.
- **Security:** a foreign id is a 404. Never log a secret, a token, a
  signature or an IP list in plaintext error messages.

## 5. Schema design: one approval for Wave 0

Conventions applied throughout:

- UUID primary keys (`HasUuids`)
- `foreignUuid` plus an index that leads with it
- `organization_id` leads one index on every organization-owned table
- statuses are a string column plus an enum cast
- money is a `bigInteger` named `_micros`
- timestamps hold UTC with no time zone
- email is lower-case, with a `LowercasesEmail` model and a check constraint
- every migration has a `down()` that reverses it
- every migration runs on pgsql, SQLite and MySQL

**Approve or amend the whole block.**

### 5.1 `platform_settings` (T01): platform-wide, not organization-owned
`2026_12_21_000100_create_platform_settings_table.php`
```text
platform_settings            platform-wide
  id              uuid        primary key
  key             string(100) not null, cast to PlatformSettingKey (signup_mode | ai_kill_switch)
  value           json        not null
  updated_by_id   uuid        null, references users, set null on delete   (null = set by console/seed, or that admin was deleted)
  created_at, updated_at
  unique  (key)
  index   (updated_by_id)
```

- **Reads:** by `key`, cached for 60 s under the fixed key
  `platform-setting:<key>`. The cache is forgotten on write, and a miss reads
  the row.
- **No row:** the config default in a new `config/platform.php`
  (`signup_mode=open`, `ai_kill_switch=false`).
- **Why not Pennant:** Pennant's store is `array`, so nothing persists.

### 5.2 `waitlist_entries` (T12): platform-wide
`2026_12_22_000100_create_waitlist_entries_table.php`
```text
waitlist_entries             platform-wide
  id              uuid        primary key
  email           string      not null, lower case (LowercasesEmail + check waitlist_entries_email_lowercase on pgsql/mysql)
  name            string      null   (null = the person did not give one)
  status          string      not null, default 'pending', cast to WaitlistStatus (pending | approved | rejected)
  decided_by_id   uuid        null, references users, set null on delete   (null = undecided, or the admin was deleted)
  decided_at      timestamp   null   (null = undecided)
  created_at, updated_at
  unique  (email)
  index   (status, created_at)     admin list filtered by status, newest first
  index   (decided_by_id)
```

- **On registration:** the entry is deleted in the same transaction that
  creates the user.
- **A rejected email re-applying:** gets the same generic "thanks" response.
  The page never says whether an email is on the list.

### 5.3 `ai_credit_reservations` (T13): organization-owned (see Q1)
`2026_12_22_000200_create_ai_credit_reservations_table.php`
```text
ai_credit_reservations       organization-owned
  id              uuid        primary key
  organization_id uuid        not null, references organizations, cascade on delete
  user_id         uuid        null, references users, set null on delete   (null = member deleted after the run)
  run_id          string(64)  not null   (same type as ai_audit_logs.run_id)
  amount_micros   bigInteger  not null   (check amount_micros > 0 on pgsql/mysql)
  status          string      not null, default 'held', cast to AiReservationStatus (held | settled | released)
  expires_at      timestamp   not null   (held past this = released by the sweep)
  settled_at      timestamp   null       (null = still held, or released)
  created_at, updated_at
  unique  (organization_id, run_id)      also the organization_id-leading index
  index   (organization_id, status)      budget check sums held rows
  index   (status, expires_at)           cross-organization sweep
  index   (user_id)
```

- **Delete behaviour:** rows go with their organization.
- **Atomicity:** check-and-reserve runs in one transaction after
  `Organization::lockForUpdate()` on the organization row. `AiCreditLedgerEntry::post()`
  takes no lock today, so two runs can both read the same total.
- **The check:** monthly debits on the ledger, plus held reservations, plus the
  new estimate, must not exceed the budget.
- **The ledger:** unchanged. It still records only real charges.

### 5.4 `support_access_grants` (T09): organization-owned, plus a link column
`2026_12_22_000300_create_support_access_grants_table.php`
```text
support_access_grants        organization-owned
  id              uuid        primary key
  organization_id uuid        not null, references organizations, cascade on delete
  granted_by_id   uuid        null, references users, set null on delete   (null = granter deleted; grant stands until expiry)
  note            string(500) null       (null = no reason given)
  expires_at      timestamp   not null   (≤ now + config impersonation.grant_max_hours, default 72)
  revoked_at      timestamp   null       (null = not revoked)
  revoked_by_id   uuid        null, references users, set null on delete
  created_at, updated_at
  index   (organization_id, expires_at)  "active grant for this organization" lookup and settings list
  index   (granted_by_id)
  index   (revoked_by_id)
```

`2026_12_22_000310_add_support_access_grant_id_to_impersonation_logs_table.php`
```text
impersonation_logs  + support_access_grant_id  uuid  null, references support_access_grants, set null on delete
                      index (support_access_grant_id)
  (null = grant not required by config, or the grant's organization was deleted)
```

### 5.5 `organizations`: network policy (T10)
`2026_12_22_000400_add_network_policy_to_organizations_table.php`
```text
organizations  + allowed_ip_ranges     json               null   (null = no restriction; else list of {cidr: string, label: string|null}, ≤ 50 entries)
               + idle_timeout_minutes  unsignedSmallInteger null (null = platform session lifetime; validated 5..1440)
```

- **Indexes:** none. Both values are read off the organization row that
  `ResolveOrganization` already loaded.
- **Archive and restore (T11):** no schema. Archive uses the existing
  `deleted_at`. The purge window comes from config
  (`organizations.archive_retention_days`, default 30).

### 5.6 `activity_log` hash chain (T14)
`2026_12_21_000200_create_audit_chains_table.php`
```text
audit_chains                 one row per chain (one per organization, one 'platform')
  id                 uuid        primary key
  chain_key          string(64)  not null   ('organization:<uuid>' | 'platform')
  organization_id    uuid        null, references organizations, cascade on delete   (null = the platform chain)
  head_hash          string(64)  not null   (hash of the newest row; genesis = 64 zeros)
  head_activity_id   unsignedBigInteger null (null = chain has no rows yet)
  anchor_hash        string(64)  not null, default 64 zeros   (expected previous_hash of the oldest surviving row)
  anchor_activity_id unsignedBigInteger null (null = never pruned)
  anchored_at        timestamp   null
  created_at, updated_at
  unique  (chain_key)
  index   (organization_id)
```

`2026_12_21_000210_add_hash_chain_to_activity_log_table.php`
```text
activity_log   + previous_hash  string(64)  null
               + hash           string(64)  null
               index (organization_id, id)      verify walks a chain in id order
  null = a row written before chaining existed. verify accepts nulls only before the
  chain's first hashed row; a null after it is reported as tampering.
```

- **Nullable on purpose:** this adds columns to a table that has rows,
  without `migrate:fresh` (a NOT NULL column needs a default).
- **Concurrency:** writes lock the `audit_chains` row (`lockForUpdate`) inside
  the transaction before insert, so id order within a chain is chain order.
- **Pruning:** a prune moves the anchor to the hash of the last deleted row, in
  the same transaction as the delete.

### 5.7 `organization_exports` (T15): organization-owned
`2026_12_23_000100_create_organization_exports_table.php`
```text
organization_exports         organization-owned
  id               uuid        primary key
  organization_id  uuid        not null, references organizations, cascade on delete
  requested_by_id  uuid        null, references users, set null on delete
  status           string      not null, default 'pending', cast to OrganizationExportStatus (pending | building | ready | failed | expired)
  disk             string      not null
  path             string      null    (null until ready; cleared on expiry)
  size_bytes       bigInteger  null    (null until ready)
  checksum_sha256  string(64)  null    (null until ready)
  failure_reason   string      null    (null unless failed; a fixed message key, never an exception text)
  completed_at     timestamp   null
  expires_at       timestamp   null    (null until ready; ready + config gdpr-style window, default 7 days)
  created_at, updated_at
  index   (organization_id, created_at)   settings list
  index   (requested_by_id)
  index   (status, expires_at)            prune sweep
```

The file goes when its organization goes. The prune command also deletes the
file from disk when it expires the row.

### 5.8 `ai_confirm_tokens.run_id` (T17)
`2026_12_23_000200_add_run_id_to_ai_confirm_tokens_table.php`
```text
ai_confirm_tokens  + run_id  string(64)  null   (null = proposed from a form block, not by an agent run)
                   index (organization_id, created_at)   inbox list, newest first
```

### 5.9 `organizations.logo_path` (T18)
`2026_12_23_000300_add_logo_path_to_organizations_table.php`
```text
organizations  + logo_path  string  null   (null = no logo; the UI shows initials)
```

### 5.10 Row-level security (T16): policies only, no tables
`2026_12_24_000100_enable_row_level_security.php` runs on pgsql only. On
SQLite and MySQL it does nothing.

- **Which tables:** every table that has an `organization_id` column, read from
  `information_schema` at migrate time.
- **What it runs on each:**
  ```sql
  ALTER TABLE <t> ENABLE ROW LEVEL SECURITY;   -- not FORCE: the owner role (migrations) is unaffected
  CREATE POLICY organization_isolation ON <t>
    USING      (organization_id = NULLIF(current_setting('app.organization_id', true), '')::uuid
                OR current_setting('app.rls_bypass', true) = 'on')
    WITH CHECK (same expression);
  ```
- **`down()`:** drops the policies and disables RLS.
- **Nullable `organization_id`** (`activity_log`, `impersonation_logs`): those
  rows are visible only under bypass.
- **Tables not covered:** tables without the column (`organizations`, `users`,
  Spatie's `team_id` tables). The design names these as not covered.

## 6. Waves at a glance

| Wave | Tasks (merge order) | Parallel | Depends on |
| --- | --- | --- | --- |
| 0 | owner: approve section 5, commit the two plan files, answer section 10, approve the worker count | 0 | none |
| 1 | T01 platform settings → T14 M3 → T02 A1 → T03 A2 → T04 A3 → T05 A5 | 6 | wave 0 |
| R1 | Opus review of the wave-1 diff, plus attack-review on T03 | 1-2 | wave 1 |
| 2 | T10 A7 network → T09 A6 → T11 A7 archive → T12 M1 → T13 A4+M2 → T06 A8 | 6 | T01 for T12/T13, T02 for T11 |
| R2 | Opus review, plus attack-review on T09, T10, T11 and T12 | 1-2 | wave 2 |
| 3 | T18 M7 → T15 M4 → T17 M6 → T19 M8 → T20 M9 | 5 | T10 for T19, T13 for T17, T11 for T18 |
| R3 | Opus review, plus attack-review on T15 and T19 | 1-2 | wave 3 |
| 4 | T07 M11 → T22 M12 → T21 M10 → T16 M5 | 4 | every schema task for T16, every model for T21, all `.ai/rules` edits for T22 |
| R4 | Opus review, plus attack-review on T16 | 1-2 | wave 4 |
| V | final verification (section 9) | 1 integrator + 1 reviewer | R4 |

## 7. Task specs

Some fields are the same for every task:

- **Tier:** `sonnet`. No task is mechanical enough for haiku.
- **Commit message:** written by the integrator.
- **"Owns":** the files the worker creates or modifies.
- **"Shared":** the hotspot edits it makes at its anchor.

---

### Wave 1

#### T01: Platform settings foundation (supports A4 and M1)
- **Command (decides it):** `vendor/bin/pest tests/Feature/PlatformSettingsTest.php tests/Unit/Support/PlatformSettingsTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** none. **Skills:** database-design,
  platform-ops. **Rules:** app, database, models, platform-ops, resources,
  http-routes.
- **Owns:**
  - migration 5.1
  - `app/Models/PlatformSetting.php` and its factory
  - `app/Enums/PlatformSettingKey.php`, `app/Enums/SignupMode.php` (open | invite_only | waitlist)
  - `app/Support/PlatformSettings.php` (typed getters
    `signupMode(): SignupMode` and `aiKillSwitch(): bool`, plus a setter)
  - `app/Actions/UpdatePlatformSettings.php`
  - `app/Http/Controllers/Admin/AdminPlatformSettingController.php` (edit, update)
  - `app/Http/Requests/UpdatePlatformSettingsRequest.php`
  - `app/Data/PlatformSettingsData.php`
  - `resources/js/pages/admin/settings.tsx`
  - `config/platform.php`
- **Shared:**
  - `routes/web.php`: `admin/settings` GET and PATCH in the
    `EnsurePlatformAdmin` group, before `admin/{page}`
  - admin nav link
  - `lang/*/ui.php` key `platform_settings`
  - `config/conventions.php` `non_resource_models` line
- **Behaviour:**
  - The admin page shows a signup-mode select and an "AI disabled platform-wide"
    switch.
  - Update writes an activity-log entry naming the old and new values, with
    the causer set to the admin.
  - A non-admin gets 404 (existing gate).
  - An invalid enum value gets 422.
  - Reads are cached for 60 s under the fixed key
    `platform-setting:<key>`, and the cache is forgotten on write.
  - A missing row returns the config default.
- **Failure modes:**
  - A cache miss reads the database. If the database is down, the read falls
    back to the config default.
  - The setter validates the value type for each key.
- **Tests:** `tests/Feature/PlatformSettingsTest.php`,
  `tests/Unit/Support/PlatformSettingsTest.php`.

#### T14: M3 hash-chained audit log, verify command, chain survives pruning
- **Command (decides it):** `vendor/bin/pest tests/Feature/AuditChainTest.php tests/Feature/Console/VerifyAuditChainCommandTest.php tests/Feature/Console/PruneAuditLogCommandTest.php tests/Unit/Support/AuditChainHasherTest.php --compact --no-coverage`
- **Effort:** high. **Depends on:** none. **Skills:** database-design,
  org-access. **Rules:** app, database, models, platform-ops (`config/audit.php`).
- **Owns:**
  - migrations 5.6
  - `app/Models/AuditChain.php` and its factory
  - `app/Support/AuditChain/Hasher.php`, `app/Actions/AppendToAuditChain.php`
  - `app/Models/Activity.php` (creating hook; `update` and `delete` throw,
    as `AiCreditLedgerEntry` does)
  - `app/Console/Commands/PruneAuditLogCommand.php` (anchor per chain in the
    same transaction)
  - `app/Console/Commands/VerifyAuditChainCommand.php` (`audit:verify
    {--organization=}`)
- **Shared:**
  - `routes/console.php`: `audit:verify` daily, after `audit:prune`
  - `config/conventions.php` line for `AuditChain`
- **Behaviour:**
  - `hash = sha256(previous_hash . "\n" . canonical_json(fields))`.
  - The fields are `organization_id`, `log_name`, `description`,
    `subject_type`, `subject_id`, `event`, `attribute_changes`, `properties`
    and `created_at` (UTC, ISO 8601, second precision).
  - **The causer is deliberately not hashed.**
    `app/Actions/DeleteAccount.php:75-78` nulls `causer_type` and `causer_id`
    on every row a deleted user authored (GDPR anonymisation). Hashing the
    causer would make that legal rewrite look like tampering. Name it as a
    `Known limit:` in the docblock: a rewrite of who did something is not
    detected, a rewrite of what was done is.
  - The model's `update` and `delete` throwing is safe with that path: it
    uses `DB::table`, and `GdprPurgeCommand` only creates rows.
  - Canonical JSON decodes and then recursively key-sorts.
  - The writer takes the chain row with `lockForUpdate` and creates it when
    missing (`insertOrIgnore`, then select for update).
  - Prune: for each chain, set `anchor_hash` and `anchor_activity_id` to the
    last row it deletes, in the same transaction as the delete.
  - `audit:verify` walks each chain in id order. The first surviving row's
    `previous_hash` must equal `anchor_hash`. Every hash must recompute, the
    last hash must equal `head_hash` (catches tail truncation), and a null
    hash after the first hashed row counts as tampering.
  - It exits 1 and names the chain and the first bad row id. It never prints
    row contents.
- **Failure modes covered by tests:**
  - a row edited through the query builder
  - a row deleted mid-chain
  - the tail deleted
  - a row re-ordered
  - verify passing after a prune
  - two orgs' chains staying independent
  - the platform chain (`organization_id` null)
- **Tests:** `tests/Feature/AuditChainTest.php`,
  `tests/Feature/Console/VerifyAuditChainCommandTest.php`,
  `tests/Unit/Support/AuditChainHasherTest.php`, and a new
  `tests/Feature/Console/PruneAuditLogCommandTest.php` (no prune test file
  exists today), which checks that the anchor is written and that verify
  passes after a prune.

#### T02: A1 reserved organization slugs
- **Command (decides it):** `vendor/bin/pest tests/Unit/Rules/NotReservedSlugTest.php tests/Feature/ReservedSlugTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** none. **Rules:** app, http-routes.
- **Owns:**
  - `app/Rules/NotReservedSlug.php`
  - `app/Support/ReservedSlugs.php`. Its list is built from `config` plus every
    first path segment of the registered web routes, computed when called.
  - `app/Actions/CreateOrganization.php` (`uniqueSlug` skips reserved slugs,
    the same way it skips taken ones)
  - `app/Http/Requests/UpdateOrganizationRequest.php` (adds the rule)
  - `app/Http/Requests/CreateOrganizationRequest.php` if it takes a slug
- **Shared:**
  - `config/organizations.php` key `reserved_slugs`: host labels such as
    `www`, `api`, `admin`, `app`, `mail`, `mcp`, `docs`, `status`, `static`,
    `assets`, `cdn`, `help`, `support`, `billing`, `login`, `register`,
    `settings`
  - lang validation message
- **Behaviour:**
  - A reserved slug is refused on rename (422) and avoided on create.
  - Matching ignores case.
  - `SubdomainOrganizationResolver` never resolves a reserved label. Add the
    guard there too, so a pre-existing bad row cannot capture `admin.`.
- **Tests:** `tests/Unit/Rules/NotReservedSlugTest.php`,
  `tests/Feature/ReservedSlugTest.php`.

#### T03: A2 Standard Webhooks headers (attack-review)
- **Command (decides it):** `vendor/bin/pest tests/Feature/StandardWebhooksHeadersTest.php tests/Feature/WebhookSignatureTest.php tests/Feature/WebhookDeliveryTest.php tests/Feature/WebhookSecretLogCanaryTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** none. **Skills:** platform-ops,
  attack-review. **Rules:** platform-ops, admin-analytics-…-webhooks.
- **Owns:**
  - `app/Webhooks/Signature.php`
  - `app/Jobs/SendWebhookDelivery.php` (headers block around :112)
  - `app/Actions/CreateWebhookEndpoint.php` (secret format)
  - `config/webhooks.php`
  - `tests/Feature/WebhookSignatureTest.php`, `tests/Feature/WebhookDeliveryTest.php`
  - `.ai/rules/platform-ops.md` (the HMAC line)
  - `.ai/guidelines/platform-ops.blade.php:8`, the same line in the source of
    `AGENTS.md`. The integrator then regenerates **outside the sandbox**
    (`php artisan boost:install --guidelines --skills --no-interaction`).
    `GuidelinesAreCurrentTest` fails until it does.
  - `SECURITY.md` and `wiki/operations/ops-webhooks.md`. Those two get
    text-only edits by this worker because they name `X-Signature`.
- **Behaviour (spec read raw from standard-webhooks `spec/standard-webhooks.md`):**
  - Headers:
    - `webhook-id`: the delivery's uuid, prefixed `msg_`, stable across
      retries.
    - `webhook-timestamp`: unix seconds.
    - `webhook-signature`: `v1,<base64(HMAC-SHA256(key, "{id}.{timestamp}.{body}"))>`.
  - The key is the base64-decoded bytes after `whsec_`.
  - New secrets are `'whsec_'.base64_encode(random_bytes(32))`. Existing
    endpoints are disposable data (per memory). Document that a secret
    without the prefix is used as raw bytes.
  - `X-Signature` and `X-Timestamp` are removed. There are no consumers yet,
    which the owner confirmed in the brief.
  - `Signature::verify` accepts a space-separated list of `v1,` signatures,
    compares each with `hash_equals`, and enforces the tolerance.
  - The id and timestamp never come from the payload.
- **Security:**
  - The canary test stays green. The signature and the secret are never
    logged.
  - The SSRF double check is untouched.
- **Tests:** the two existing files above, updated, plus a new
  `tests/Feature/StandardWebhooksHeadersTest.php`. One case is a known-answer
  test against the spec's published example vector, if the spec provides one.
  Otherwise it is a vector computed independently in the test with
  `hash_hmac`.

#### T04: A3 HIBP breached-password check
- **Command (decides it):** `vendor/bin/pest tests/Feature/BreachedPasswordTest.php tests/Feature/Controllers/UserControllerTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** none. **Rules:** app, bootstrap.
- **Owns:**
  - `app/Providers/AppServiceProvider.php`: `Password::defaults(fn () =>
    Password::min(8)->uncompromised(threshold))`, applied only when
    `config('security.password_uncompromised')` is true
  - `config/security.php`: keys `password_uncompromised` (env
    `PASSWORD_UNCOMPROMISED`, default true) and `password_uncompromised_threshold`
    (default 0)
  - `phpunit.xml`: `<env name="PASSWORD_UNCOMPROMISED" value="false"/>`
  - `.env.example`
- **Behaviour:**
  - On by default outside tests.
  - The HIBP k-anonymity call is made by Laravel's rule. Only the first 5
    characters of the SHA-1 prefix leave the machine.
  - If HIBP is unreachable, the rule passes (Laravel's own behaviour). Name
    that as a `Known limit:` in the provider docblock.
  - Keep the existing minimum length. Read the current one first.
- **Tests:** `tests/Feature/BreachedPasswordTest.php`. With the config on and
  `Http::fake` against `api.pwnedpasswords.com/range/*`, a breached password
  gets 422 on register and on password update, and a clean one passes. The
  existing `UserControllerTest` `passwordRules` assertion must stay green.

#### T05: A5 member self-leave and ownership transfer
- **Command (decides it):** `vendor/bin/pest tests/Feature/OrganizationLeaveTest.php tests/Feature/OrganizationOwnershipTransferTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** none. **Skills:** org-access.
  **Rules:** app, policies, http-routes, actions.
- **Owns:**
  - `app/Actions/LeaveOrganization.php`, `app/Actions/TransferOrganizationOwnership.php`
  - `app/Http/Controllers/OrganizationLeaveController.php`,
    `app/Http/Controllers/OrganizationOwnershipTransferController.php`
  - `app/Http/Requests/TransferOrganizationOwnershipRequest.php`
  - the member page component: find the members page under
    `resources/js/pages/organization-member/`. Add `leave-organization.tsx` and
    `transfer-ownership.tsx` under `resources/js/components/`.
- **Shared:**
  - `routes/web.php`, in the organization group with `not-impersonating`:
    `POST organization/leave` and `POST organization/ownership-transfer`
  - `lang` key `membership_lifecycle`
- **Behaviour:**
  - **Leave:**
    - Reuses `AssertNotLastActiveOwner`, so the last owner is refused (422,
      existing message).
    - Removes the membership and the org roles, using the same path as
      `RemoveOrganizationMembership`.
    - Switches `current_organization_id` to another active membership, or
      to null.
    - A personal organization cannot be left.
    - Requires password confirmation (`password.confirm`).
  - **Transfer:**
    - Only an owner may transfer.
    - The target must be an active member of the same org. A foreign or
      unknown membership id is a 404 through the scoped query.
    - In one transaction: assign the owner role to the target, then demote
      the actor to admin through `UpdateOrganizationMembershipRole`, which
      runs the guard.
    - Activity log entries for both.
  - Both are forbidden during impersonation.
- **Tests:** `tests/Feature/OrganizationLeaveTest.php`,
  `tests/Feature/OrganizationOwnershipTransferTest.php`. They cover the
  negative cases: last owner, foreign id, non-owner transfer, impersonating.

---

### Wave 2

#### T10: A7a per-organization IP allowlist and idle timeout (attack-review). Merge first in wave 2.
- **Command (decides it):** `vendor/bin/pest tests/Feature/OrganizationNetworkPolicyTest.php tests/Feature/OrganizationIdleTimeoutTest.php tests/Unit/Rules/IpRangeTest.php --compact --no-coverage`
- **Effort:** high. **Depends on:** T02 (merged; shares `config/organizations.php`).
  **Skills:** org-access, platform-ops, attack-review. **Rules:** app,
  database, models, bootstrap, platform-ops (middleware), http-routes.
- **Owns:**
  - migration 5.5
  - `app/Http/Middleware/EnforceOrganizationNetworkPolicy.php`
  - `app/Http/Middleware/EnforceOrganizationIdleTimeout.php`
  - `app/Support/OrganizationNetworkPolicy.php` (`IpUtils::checkIp` over
    the CIDRs)
  - `app/Rules/IpRange.php`
  - `app/Http/Controllers/OrganizationSecurityController.php` (edit, update)
  - `app/Http/Requests/UpdateOrganizationSecurityRequest.php`
  - `app/Data/OrganizationSecurityData.php`
  - `resources/js/pages/organization/security.tsx`
  - `app/Models/Organization.php` (casts)
- **Shared:**
  - `bootstrap/app.php`: append both middleware to the `web` group after
    `ResolveOrganization`. Add `trustProxies(at: env-driven
    config('security.trusted_proxies'))` in `config/security.php`, because
    the app has no proxy trust today, so `$request->ip()` is the proxy
    behind a load balancer.
  - `routes/api.php`: add the network middleware after
    `EnsureTokenMatchesOrganization`
  - `routes/web.php` security routes
  - settings nav entry
  - `lang` key `organization_security`
  - `config/organizations.php` key `idle_timeout_bounds`
- **Behaviour:**
  - **Allowlist:**
    - An empty or null list allows any IP.
    - Otherwise web, API and (later) MCP requests from outside the list get
      **403** with a generic page or JSON. This is not a 404: the person is
      a member and knows the org exists.
    - Super-admins are not exempt, so impersonation from outside the list is
      refused too.
    - **Exempt routes**, so an account is never bricked. A member outside
      the list can still reach: logout, the organization switch,
      organization create, the profile, password, 2FA and passkey settings,
      and email verification. The middleware keeps an explicit list of route
      names, and each one is tested.
  - **Self-lockout:**
    - Saving a list that does not contain the saver's current IP is refused
      (422 naming the current IP), unless the request passes
      `confirm_lockout=true` and the user re-confirms their password.
    - An invalid CIDR, or more than 50 entries, gets 422.
    - IPv6 is supported.
  - **Idle timeout:**
    - The session key `organization_last_activity.<org_id>` is updated each
      request.
    - When idle passes the org's minutes, the middleware logs out
      (`Auth::logout`, session invalidate) and redirects to login with a
      flash.
    - The API and MCP are unaffected (tokens).
    - It never exceeds the global lifetime.
  - Both settings write activity-log entries. The audit row never contains
    the IP list (it contains a count).
- **Tests:**
  - `tests/Feature/OrganizationNetworkPolicyTest.php` covering web, API,
    lockout guard, IPv6 and a foreign org's settings (404)
  - `tests/Feature/OrganizationIdleTimeoutTest.php` (frozen time plus travel)
  - `tests/Unit/Rules/IpRangeTest.php`

#### T09: A6 customer-approved support access (attack-review)
- **Command (decides it):** `vendor/bin/pest tests/Feature/SupportAccessGrantTest.php tests/Feature/ImpersonationRequiresGrantTest.php --compact --no-coverage`
- **Effort:** high. **Depends on:** none in wave 2. Merge it after T10,
  because both edit `bootstrap/app.php`. **Skills:** org-access,
  database-design, platform-ops, attack-review. **Rules:** app, database,
  models, policies, http-routes.
- **Owns:**
  - migrations 5.4
  - `app/Models/SupportAccessGrant.php` and its factory
  - `app/Policies/SupportAccessGrantPolicy.php` (two gates, `support-access.manage`)
  - `app/Actions/GrantSupportAccess.php`, `app/Actions/RevokeSupportAccess.php`
  - `app/Actions/StartImpersonation.php` (require an active grant for the
    target's current organization, then store `support_access_grant_id`)
  - `app/Http/Middleware/EndImpersonationWithoutGrant.php`
  - `app/Http/Controllers/SupportAccessGrantController.php` (index, store, destroy)
  - `app/Http/Requests/StoreSupportAccessGrantRequest.php`
  - `app/Data/SupportAccessGrantData.php`
  - `resources/js/pages/organization/support-access.tsx`
  - `config/impersonation.php` if absent, otherwise the existing impersonation
    config: `require_customer_grant` (default true) and `grant_max_hours`
    (default 72)
- **Shared:**
  - `bootstrap/app.php`: the web append, after `ReadOnlyWhileImpersonating`
  - `routes/web.php` (org group)
  - `PermissionCatalog` `support-access.manage` (owner and admin templates;
    check `RoleTemplateSeeder`)
  - settings nav
  - `lang` key `support_access`
  - `config/conventions.php` line
- **Behaviour:**
  - **Grant and revoke:**
    - A member with the permission grants access with a duration
      (1 h-72 h) and an optional note.
    - At most one active grant per org. Granting again extends it.
    - Revoke sets `revoked_at` and `revoked_by_id`.
  - **Starting impersonation:** refused (`AuthorizationException`, the
    existing 403 path) when config requires a grant and there is no active
    grant for `target->current_organization_id`.
  - **Ending impersonation:**
    - The middleware ends an impersonation whose grant has expired or been
      revoked, or whose impersonated session switched to an org without a
      grant. It does this on the next request.
    - It also blocks the organization switch during impersonation unless
      the destination has a grant.
  - The impersonation log links the grant.
  - The org members see the active grant and past grants, with which staff
    used them, read from `impersonation_logs` filtered to the org.
  - Activity log entries for grant and revoke.
  - Grant ids come through the scoped query, so another org's id is a 404.
- **Tests:**
  - `tests/Feature/SupportAccessGrantTest.php`
  - `tests/Feature/ImpersonationRequiresGrantTest.php`, covering no grant,
    expired, revoked mid-session, org switch, config off, foreign grant id
    (404) and a member without the permission (403)

#### T11: A7b organization archive, restore and purge
- **Command (decides it):** `vendor/bin/pest tests/Feature/OrganizationArchiveTest.php tests/Feature/Console/PurgeArchivedOrganizationsCommandTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** T02. **Skills:** org-access.
  **Rules:** app, policies, http-routes, cache.
- **Owns:**
  - `app/Actions/ArchiveOrganization.php`, `app/Actions/RestoreOrganization.php`
  - `app/Console/Commands/PurgeArchivedOrganizationsCommand.php`
    (`organizations:purge-archived`)
  - `app/Http/Controllers/ArchivedOrganizationController.php` (index, update
    = restore)
  - `resources/js/pages/organization/archived.tsx`
  - `resources/js/components/archive-organization.tsx`, plus its mount in
    `resources/js/pages/organization/edit.tsx` (danger zone)
- **Shared:**
  - `routes/web.php`: `DELETE organization` with
    `organization.delete` and `password.confirm`, plus the archived list and
    restore in the auth group *without* `organization`
  - `routes/console.php`: purge daily
  - `config/organizations.php` key `archive_retention_days`
  - `lang` key `organization_archive`
- **Behaviour:**
  - **Archive:**
    - Soft-deletes the org.
    - Moves every member whose `current_organization_id` is this org to
      another active membership, or to null.
    - Personal orgs cannot be archived.
    - Requires the owner role (`organization.delete`) plus password
      confirmation.
  - **Restore:**
    - The archived list shows orgs where the user held the owner role,
      read with `withTrashed` and `withoutOrganizationScope`, with a
      comment.
    - Restore is allowed within the retention window. Past it, 404.
  - **Purge:** force-deletes orgs archived longer than the window. The
    cascades remove the data.
  - **File cleanup:** files go through an extension point, the
    `App\Contracts\PurgesOrganizationFiles` interface. Implementations are
    listed in `config/organizations.php` key `file_purgers`. T11 ships the
    `temp_uploads` purger. T15 (exports) and T18 (logos) register their own
    in wave 3.
  - **Slugs:** archived orgs keep their slug (existing rule).
- **Tests:** `tests/Feature/OrganizationArchiveTest.php`,
  `tests/Feature/Console/PurgeArchivedOrganizationsCommandTest.php`. They
  cover a non-owner (403), a foreign org (404), restore past the window,
  and purge leaving other orgs alone.

#### T12: M1 signup modes and waitlist approval (attack-review)
- **Command (decides it):** `vendor/bin/pest tests/Feature/SignupModeTest.php tests/Feature/WaitlistTest.php --compact --no-coverage`
- **Effort:** high. **Depends on:** T01. **Skills:** database-design,
  platform-ops, attack-review. **Rules:** app (email lower-casing), database,
  models, http-routes.
- **Owns:**
  - migration 5.2
  - `app/Models/WaitlistEntry.php` (`LowercasesEmail`) and its factory
  - `app/Enums/WaitlistStatus.php`
  - `app/Actions/JoinWaitlist.php`, `app/Actions/DecideWaitlistEntry.php`,
    `app/Actions/AssertRegistrationAllowed.php`
  - `app/Actions/CreateUser.php`. This is the single chokepoint: it calls
    `AssertRegistrationAllowed`, which covers `UserController@store` **and**
    `LinkSocialAccount`.
  - `app/Http/Controllers/WaitlistController.php` (create, store; public,
    `friction` middleware)
  - `app/Http/Controllers/Admin/AdminWaitlistController.php` (index, update)
  - `app/Notifications/WaitlistApproved.php` (signed register link)
  - `resources/js/pages/waitlist/create.tsx`, `resources/js/pages/admin/waitlist.tsx`
  - the register page: read the mode prop and show the waitlist link when not
    open
- **Shared:**
  - `routes/web.php` (guest group and admin group)
  - admin nav
  - `lang` key `waitlist`
  - `config/conventions.php` line
- **Behaviour:**
  - `open`: as today.
  - `invite_only`: registration is allowed only when a pending, unexpired
    `organization_invitations` row exists for the lower-cased email.
  - `waitlist`: the register page points to the waitlist. Registration is
    allowed only for an approved entry. Approval mails a signed, expiring
    link that pre-fills the email.
  - Social login that would create a new user follows the same rule. An
    existing user can always sign in.
  - Refusal is a 403 page that says registration is closed. It never says
    whether an email is on the list or invited.
  - The waitlist submit always answers the same way. It is throttled and
    uses `ProtectPublicForm`.
  - Approving or rejecting writes the activity log.
- **Tests:**
  - `tests/Feature/SignupModeTest.php`: every mode, both the register and
    the social paths, mixed-case email
  - `tests/Feature/WaitlistTest.php`: join, duplicate, approve, signed link
    tampered or expired, non-admin 404

#### T13: A4 global AI kill switch and M2 budget reserve-then-settle
- **Command (decides it):** `vendor/bin/pest tests/Feature/Ai/AiKillSwitchTest.php tests/Feature/Ai/AiBudgetReservationTest.php tests/Feature/Ai/AiQuotaTest.php tests/Feature/Console/ReleaseStaleAiReservationsCommandTest.php --compact --no-coverage`
- **Effort:** high. **Depends on:** T01. **Skills:** ai-layer,
  database-design. **Rules:** ai, app, database, models, cache.
- **Owns:**
  - migration 5.3
  - `app/Models/AiCreditReservation.php` and its factory
  - `app/Enums/AiReservationStatus.php`
  - `app/Actions/ReserveAiCredits.php`, `app/Actions/SettleAiReservation.php`
  - `app/Console/Commands/ReleaseStaleAiReservationsCommand.php`
  - `app/Ai/Middleware/EnforceQuota.php`
  - `app/Support/AiQuota.php`
  - `app/Ai/Middleware/RecordAudit.php` (settle after the run)
  - `app/Support/AiAvailability.php` (the kill switch hides the AI UI)
  - `config/ai.php` keys `quotas.reservation_micros` and
    `quotas.reservation_ttl_minutes`
- **Shared:**
  - `routes/console.php`: release stale, every five minutes
  - `config/install.php`: the new non-`app/Ai` files join the `ai` layer
  - `config/conventions.php` line
  - `HandleInertiaRequests` only if the availability prop is built there
- **Behaviour:**
  - **Kill switch on:**
    - `EnforceQuota` refuses every first step with a Blocked audit row and
      reason "AI is turned off for the platform", before any provider
      call.
    - The UI hides the assistant and the AI fields through `AiAvailability`.
    - MCP tools refuse too: the MCP path goes through the same
      `AiAvailability` check, so add one if absent.
  - **Reserve:**
    - On the first step: in a transaction, `Organization::lockForUpdate()`,
      then the existing request limits, then
      `monthly debits + held + estimate <= budget`.
    - It inserts a held reservation keyed by `run_id`, otherwise Blocked.
    - The estimate comes from config, or from the tier's max tokens times the
      price where `AiPricing` allows.
  - **Settle:** when `RecordAudit` debits actual cost at the end of the run,
    it marks the reservation settled in the same transaction.
  - **Failure:** a run that throws marks the reservation released.
  - **Sweep:** releases held reservations past `expires_at`.
- **Tests:**
  - `tests/Feature/Ai/AiKillSwitchTest.php`
  - `tests/Feature/Ai/AiBudgetReservationTest.php`, which must include the
    concurrency case: two reservations whose sum crosses the budget, the
    second refused. Follow the lock pattern in
    `tests/Feature/Ai/ConfirmTokenLockTest.php`. Two sequential calls do not
    prove the lock.
  - `tests/Feature/Console/ReleaseStaleAiReservationsCommandTest.php`
  - The existing `tests/Feature/Ai` quota tests stay green. Run them in the
    command.

#### T06: A8 instruction-integrity convention test
- **Command (decides it):** `vendor/bin/pest tests/Unit/Conventions/InstructionIntegrityTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** none. **Rules:** general, docs, ci.
- **Owns:**
  - `tests/Unit/Conventions/InstructionIntegrityTest.php`
  - `tests/Fixtures/mcp-allowlist.json`
  - `bin/tamper-guard`: add the new test file and fixture to the protected
    set
  - `.github/CODEOWNERS`
- **Behaviour:**
  - **Files scanned:** `AGENTS.md`, `CLAUDE.md`, every nested `AGENTS.md`,
    `.ai/**`, `.claude/skills/**`, `.claude/hooks/**` and `.githooks/**`.
  - **Refused characters:** U+200B-200F, U+202A-202E, U+2060-2064,
    U+2066-2069, U+FEFF (except a leading BOM: refuse that too), the
    U+E0000-E007F tag block, and NUL. The test names the file, line and
    code point.
  - **`.mcp.json`:** decoded and compared **exactly** to the fixture (server
    names, command, args, env keys and `disabled`). A new server fails until
    the fixture changes, and the fixture is tamper-guarded.
  - **First run:** run it on the current tree first. Fix any genuine hit; it
    should be none.
  - **Commit:** expect the commit to need a `Gate-Change:` trailer, because
    it edits `bin/tamper-guard`.
- **Tests:** the test itself, plus a case that writes a temp file with
  U+202E and asserts it is reported (inject the scan root).

---

### Wave 3

#### T18: M7 organization logo upload
- **Command (decides it):** `vendor/bin/pest tests/Feature/OrganizationLogoTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** T11 (`edit.tsx`) and T10
  (`Organization` model). **Skills:** ux-kit. **Rules:** app, database, ux,
  resources.
- **Owns:**
  - migration 5.9
  - `app/Actions/UpdateOrganizationLogo.php`
  - `app/Http/Controllers/OrganizationLogoController.php` (store, destroy)
  - `app/Http/Requests/StoreOrganizationLogoRequest.php`
  - `resources/js/components/organization-logo-form.tsx`, plus its mount in
    `organization/edit.tsx`
  - `app/Models/Organization.php` (`logoUrl()` accessor)
  - `app/Data/OrganizationData.php`
  - `app-logo.tsx` or the org switcher, to render the logo
- **Shared:** `routes/web.php`, `lang` key `organization_logo`. Also `config/organizations.php` `file_purgers` (the logo purger).
- **Behaviour:**
  - **Upload path:** the file lands as a `TempUpload` and is scanned by
    `ScanTempUpload`. Only after `PromoteTempUpload` returns true is it
    copied to the public disk at `organization-logos/<org_id>/<random>.<ext>`
    and `logo_path` set.
  - **Accepted files:** PNG, JPEG and WebP only, ≤ 1 MB, ≤ 1024×1024. **No
    SVG**, because of script injection.
  - **Re-encode:** the image is re-encoded server-side with GD (strips
    metadata) if GD is available. Otherwise it is a `Known limit:`.
  - The old file is deleted on replace and on remove.
  - With the NullScanner, it promotes on trust, matching the import
    behaviour that `app:doctor` reports.
  - Requires `organization.update`. A foreign org is a 404.
- **Tests:** `tests/Feature/OrganizationLogoTest.php`, covering SVG refused,
  oversize, unscanned not promoted, infected refused (fake scanner),
  replace deletes the old file, and remove.

#### T15: M4 organization data export (attack-review)
- **Command (decides it):** `vendor/bin/pest tests/Feature/OrganizationExportTest.php tests/Feature/Console/PruneOrganizationExportsCommandTest.php --compact --no-coverage`
- **Effort:** high. **Depends on:** the wave-2 schema has merged, because the
  export enumerates every organization-owned model. **Skills:** org-access,
  database-design, ux-kit, attack-review. **Rules:** app, database, models,
  resources, http-routes.
- **Owns:**
  - migration 5.7
  - `app/Models/OrganizationExport.php` and its factory
  - `app/Enums/OrganizationExportStatus.php`
  - `app/Jobs/BuildOrganizationExport.php` (`OrganizationAware` plus
    `WithOrganizationContext`)
  - `app/Actions/RequestOrganizationExport.php`
  - `app/Support/OrganizationExportManifest.php`
  - `app/Console/Commands/PruneOrganizationExportsCommand.php`
  - `app/Http/Controllers/OrganizationExportController.php` (index, store,
    signed download)
  - `app/Policies/OrganizationExportPolicy.php`
  - `app/Data/OrganizationExportData.php`
  - `resources/js/pages/organization/exports.tsx`
- **Shared:**
  - `routes/web.php`
  - `routes/console.php` (prune daily)
  - `PermissionCatalog` `organization.export` (owner template only)
  - settings nav
  - `lang` key `organization_export`
  - `config/conventions.php` line
  - `config/organizations.php` `file_purgers` (the export purger)
- **Behaviour:**
  - **Request:** owner-only, and one export at a time. A pending or
    building export gets 409.
  - **Job:**
    - The job runs inside the org context.
    - It writes `<table>.jsonl` for every model using `BelongsToOrganization`,
      discovered by class scan. A coverage test asserts the list equals the
      models found.
    - It respects `$hidden`: no secret, token hash, webhook secret or
      password ever appears. A canary test checks this.
    - It includes promoted uploads and the logo.
    - It writes `manifest.json` (tables, row counts, sha256 per file,
      app version, generated_at).
    - It zips the result and stores the zip's sha256 and size.
  - **Download:**
    - A signed temporary route (30 min) that also re-checks the policy.
    - Another org's export id is a 404.
    - An expired export is a 410 and its file is gone.
  - Notify the requester when the export is ready. Write activity log entries.
- **Tests:** `tests/Feature/OrganizationExportTest.php` (an org-A export
  holds no org-B row; owner-only; secrets absent; checksum matches the file)
  and `tests/Feature/Console/PruneOrganizationExportsCommandTest.php`.

#### T17: M6 AI proposals inbox
- **Command (decides it):** `vendor/bin/pest tests/Feature/Ai/AiProposalInboxTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** T13 (`RecordAudit`). **Skills:**
  ai-layer, ux-kit, resource-spine. **Rules:** ai, app, ux, resources.
- **Owns:**
  - migration 5.8
  - `app/Support/CurrentAiRun.php` (scoped binding set by `RecordAudit` for
    the run)
  - `app/Actions/CreateConfirmToken.php` (stores `run_id` from `CurrentAiRun`
    when present)
  - `app/Ai/Middleware/RecordAudit.php` (binds and unbinds the run)
  - `app/Http/Controllers/AiProposalController.php` (add `index` using
    `ListsResources` on `AiConfirmTokenResource`, and `show`)
  - `app/Resources/Definitions/AiConfirmTokenResource.php` (`url()` points
    at the show page, plus status filters)
  - `app/Data/AiConfirmTokenData.php`
  - `resources/js/pages/ai-proposal/index.tsx`, `resources/js/pages/ai-proposal/show.tsx`
- **Shared:**
  - `routes/web.php` (`ai/proposals` GET routes)
  - settings or app nav
  - `lang` key `ai_proposals`
  - `config/install.php` (`ai` layer: controller pages)
- **Behaviour:**
  - The list is server-driven. Its filters are status (pending, confirmed,
    expired), derived in the query.
  - A member sees their own proposals. Users with `ai.view` plus the
    admin role see the org's proposals, per the policy (two gates).
  - The show page links to the audit-log entries of the same `run_id`.
  - Confirm uses the existing `POST ai/confirm/{token}`.
  - Nothing in the inbox writes except that existing confirm route.
  - A foreign token id is a 404.
- **Tests:** `tests/Feature/Ai/AiProposalInboxTest.php`, which covers the
  run link and that a token from another org is not found.

#### T19: M8 remote organization-scoped MCP endpoint (attack-review)
- **Command (decides it):** `vendor/bin/pest tests/Feature/Mcp/RemoteMcpEndpointTest.php tests/Feature/Mcp/McpProtocolTest.php --compact --no-coverage`
- **Effort:** high. **Depends on:** T10 (network middleware on token
  routes) and T13 (kill switch). **Skills:** ai-layer, platform-ops,
  attack-review. **Rules:** ai, platform-ops, http-routes.
- **Owns:**
  - `routes/ai.php`: add `Mcp::web('/mcp', StarterAiServer::class)` behind
    `config('ai.mcp.remote_enabled')` (env `AI_MCP_REMOTE`, default false).
    Middleware: `auth:sanctum`, `EnsureTokenMatchesOrganization`,
    `EnsureTokenCan:mcp:use`, `EnforceOrganizationNetworkPolicy`,
    `LogApiRequest`, `ApplyRateTier`.
  - `app/Http/Middleware/EnsureTokenCan.php`, unless an existing ability
    check fits
  - `app/Support/ApiAbilities.php` (adds `mcp:use` beside the registry-derived
    `read:*`)
  - `app/Mcp/Concerns/ResolvesMember.php`: when `OrganizationContext` is
    already bound (HTTP), use it, and require the token's user to hold an
    **active** membership there. Otherwise keep the stdio fallback.
  - `app/Http/Middleware/ValidateMcpOrigin.php` (refuses a browser `Origin`
    that is not the app URL, per the MCP HTTP transport's DNS-rebinding
    guidance)
  - `.ai/rules/ai.md`: replace "ships disabled / local only" with "remote
    endpoint ships off behind `AI_MCP_REMOTE`; token-authenticated,
    org-pinned, read-only tools"
  - `wiki/domains/ai-mcp-server.md` sections "local" and "ships disabled"
  - the api-tokens page ability picker shows `mcp:use`
- **Shared:** `config/ai.php`, `config/install.php`, `lang` key `mcp_remote`.
- **Behaviour:**
  - When off, the route is not registered (404).
  - When on, a token without `mcp:use` gets 403.
  - A revoked token gets 401.
  - A header naming another org gets 404 (existing middleware).
  - Tools stay read-only. `ProposeChange` only mints a confirm token for a
    human.
  - **Abilities bind the tools.** `mcp:use` only opens the endpoint. The
    catalog, `ListRecords` and `ShowRecord` expose only the resources whose
    `read:<key>` the token holds. Any other resource is not found, the same
    as the API. A test covers a token with `mcp:use` and only
    `read:organizations`.
  - The kill switch refuses tool calls.
  - Requests are logged and rate-limited like `/api/v1`.
  - `.mcp.json` is **not** changed (A8's allowlist).
- **Tests:** `tests/Feature/Mcp/RemoteMcpEndpointTest.php`, covering off
  (404), no ability, revoked, foreign org, inactive member, Origin refused,
  `tools/list` and one tool call scoped to the token's org, and IP
  allowlist refusal. The existing `tests/Feature/Mcp` tests stay green.

#### T20: M9 contextual help drawer over the public developer docs (shrunk)
- **Command (decides it):** `vendor/bin/pest tests/Feature/HelpDrawerTest.php tests/Unit/Actions/ResolveHelpTopicTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** none (the docs site is on `main`
  since `a60ec91`). **Skills:** ux-kit, inertia-react-development.
  **Rules:** ux, http-routes, resources.
- **Reuses (section 1a):**
  - `DocController::show` renders a page as load
    (`LoadDocPages`) → `RewriteDocLinks` → `RenderMarkdown`.
  - `docs/show.tsx` styles the prose.
- **Owns:**
  - `app/Actions/ResolveHelpTopic.php`: the current route name, or the
    longest matching name prefix, maps to `{section, page}` through
    `config('site.help_topics')`.
  - `app/Actions/RenderDocPage.php`: extracts the load → rewrite → render
    lines from `DocController::show` and returns `{section, slug, title,
    description, html}`.
  - `app/Http/Controllers/DocController.php`: `show` calls
    `RenderDocPage`. The behaviour is unchanged, and `DocsPageTest` and
    `DocsRenderTest` stay green.
  - `app/Http/Controllers/HelpController.php`: `GET help/{section}/{page}`
    returns JSON from `RenderDocPage`. It is in the auth group. An unknown
    or superseded page gets 404 (the same lookup as `DocController`, never a
    path built from input).
  - `resources/js/components/doc-prose.tsx`: the prose block lifted from
    `docs/show.tsx`, which then uses it.
  - `resources/js/components/help-drawer.tsx`: built on `detail-drawer.tsx`
    or `ui/sheet`. It fetches with `useHttp`, shows a skeleton while
    loading, takes durations from `lib/motion.ts`, renders `doc-prose`, and
    has an "open full page" link through the Wayfinder `docs.show` helper.
  - the trigger in `app-sidebar-header.tsx`
- **Shared:**
  - `config/site.php` key `help_topics`
  - `HandleInertiaRequests`: the shared `helpTopic` prop
  - `routes/web.php`
  - `lang` key `help`
  - `FEATURES.md` `### Interface`, naming `help.show`, `ResolveHelpTopic`
    and `RenderDocPage`
- **Behaviour:**
  - The trigger is hidden when no topic maps.
  - A test validates every `help_topics` entry against `LoadDocPages`, so a
    mapping to a missing page fails.
  - The drawer is keyboard-accessible and labelled.
- **Tests:** `tests/Feature/HelpDrawerTest.php`,
  `tests/Unit/Actions/ResolveHelpTopicTest.php`. The existing
  `tests/Feature/DocsPageTest.php` and `tests/Feature/DocsRenderTest.php`
  must stay green after the extraction, so the worker runs them too.

---

### Wave 4

#### T07: M11 UX convention tests (no hex, no hard-coded duration)
- **Command (decides it):** `vendor/bin/pest tests/Unit/Conventions/UxTokenConventionTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** waves 1-3 have merged, so new UI is
  scanned. **Skills:** ux-kit. **Rules:** ux, general.
- **Owns:**
  - `tests/Unit/Conventions/UxTokenConventionTest.php`
  - fixes to app-owned hits found on 2026-12-20:
    - `resources/js/app.tsx:35` (`progress.color '#4B5563'`, which should
      read the brand token)
    - `duration-300` in `components/text-link.tsx:15`,
      `pages/user-profile/edit.tsx:117`,
      `pages/user-two-factor-authentication-challenge/show.tsx:123` and
      `components/two-factor-recovery-codes.tsx:103`
  - `config/conventions.php` exceptions, with reasons
- **Behaviour:**
  - **Scope:** `resources/js/**/*.{ts,tsx}` minus the generated Wayfinder
    and types output.
  - **Hex:** flags `#rgb`, `#rrggbb` and `#rrggbbaa` in code, not in
    comments.
  - **Durations:** flags Tailwind `duration-N`, `duration-[…]` and
    `delay-N`, `ms` or `s` string literals, `setTimeout` or `setInterval`
    with a non-zero numeric literal, and `duration:` numeric object keys.
  - **Exempt:** `resources/js/lib/motion.ts`, and `resources/js/components/ui/**`
    as vendored shadcn (one exception entry with a reason).
  - **Order:** run it on the current tree first, fix app-owned hits, then
    commit.
  - **Commit:** if the commit adds a gate exception, `bin/tamper-guard` will
    ask for a `Gate-Change:` trailer. The integrator adds it with the reason.
- **Tests:** the test itself, plus a fixture-string case for each pattern.

#### T22: M12 lint of agent-doc references (shrunk: extends FeaturesPathsTest)
- **Command (decides it):** `vendor/bin/pest tests/Feature/AgentDocPathsTest.php tests/Feature/FeaturesPathsTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** T03 and T19 (their `.ai/rules` edits).
  **Rules:** docs, general.
- **Reuses:** the resolver in `tests/Feature/FeaturesPathsTest.php`. That is
  the backticked-token regex, the repo-root prefixes, `File::glob` for `*`,
  and the `Artisan::all()` lookup.
- **Owns:**
  - `tests/Pest.php`: one helper, `docReferenceProblems(string $file):
    list<string>`, moved out of `FeaturesPathsTest`. `FeaturesPathsTest`
    then calls it, with the same assertions as before.
  - `tests/Feature/AgentDocPathsTest.php`: new. It runs the helper over
    `.ai/rules/**/*.md` and `.ai/skills/**/*.md`.
- **Behaviour (added on top of the current resolver):**
  - It adds the `lang/` and `stubs/` prefixes.
  - It checks every `php artisan <name>`, not only `app:` names, against
    `Artisan::all()`.
  - It checks every `composer <script>` against `composer.json` `scripts`
    or a composer built-in.
  - A failure names the file and the line.
  - Hypothetical examples (`app/Models/Project.php` in the resource-spine
    skill) go in a small allowlist in the test, each with a reason.
  - **First run:** run it on the current tree and fix genuine stale
    references in the docs.
  - **Commit:** it edits an existing gate test, so expect a `Gate-Change:`
    trailer that names "extended, not weakened".

#### T21: M10 demo seeder
- **Command (decides it):** `vendor/bin/pest tests/Feature/DemoSeederTest.php --compact --no-coverage`
- **Effort:** medium. **Depends on:** every model task. **Rules:** app,
  models.
- **Owns:** `database/seeders/DemoSeeder.php`,
  `tests/Feature/DemoSeederTest.php`.
- **Behaviour:**
  - It throws a `RuntimeException` and writes nothing when
    `app()->isProduction()`.
  - It is idempotent: it refuses if `demo-*@example.com` users exist,
    unless `DEMO_RESET=1`.
  - It creates 3 orgs (one with a logo-less brand palette, one with an IP
    allowlist disabled), 4-8 members each across the role templates,
    invitations, saved searches, an AI credit grant, a support-access grant
    and waitlist entries.
  - The audit activity goes through the real actions, so the hash chain is
    valid.
  - It never creates API tokens or webhook secrets.
  - It prints the sign-in emails, with the password `password`.
  - Run it with `php artisan db:seed --class=DemoSeeder`.
- **Tests:** seeded counts, `audit:verify` exits 0 afterwards, and production
  refuses.

#### T16: M5 Postgres row-level security, optional (attack-review). Merge last.
- **Command (decides it):** `vendor/bin/pest tests/Unit/Conventions/RowSecurityConventionTest.php tests/Feature/RowSecurityTest.php --compact --no-coverage`
- **Effort:** high. **Depends on:** every schema task: T01, T09, T10, T12,
  T13, T14, T15, T17 and T18. **Skills:** database-design, org-access,
  attack-review. **Rules:** app, database, cache, bootstrap.
- **Owns:**
  - migration 5.10
  - `app/Support/RowSecurity.php`: `sync(?Organization)` and
    `bypass(Closure)`, both no-ops unless pgsql and
    `config('database.rls.enabled')`
  - `app/Support/OrganizationContext.php` (`set`, `forget` and `runAs` call
    `RowSecurity::sync`, and `runAs` restores in `finally`)
  - the 14 files calling `withoutOrganizationScope()`, each wrapped in
    `RowSecurity::bypass` with a comment (list them with
    `rg -l withoutOrganizationScope app`)
  - `config/database.php` keys `rls.enabled` (env `DB_RLS`, default false)
    and the `pgsql_owner` connection for migrations
  - `tests/Unit/Conventions/RowSecurityConventionTest.php`
  - `tests/Feature/RowSecurityTest.php` (group `pgsql`)
- **Behaviour:**
  - With `DB_RLS` off (the default), nothing changes.
  - With it on, the app connects as a non-owner role without `BYPASSRLS`.
  - Session-level `set_config('app.organization_id', id, false)` runs on
    every context change, and is reset on `forget` and at the end of a
    queued job.
  - With no org bound and no bypass, zero rows come back: fail-closed,
    matching `ORGANIZATIONS_STRICT`.
  - The convention test asserts that every table with `organization_id`
    has the `organization_isolation` policy, read from the pgsql catalog.
  - The feature test creates the NOLOGIN role `starter_rls_probe` and runs
    `SET LOCAL ROLE` inside the test transaction. It asserts that a
    cross-org read returns 0 rows and a cross-org insert fails `WITH CHECK`.
    It skips on SQLite.
  - Document the role setup in `wiki/` in wave V.
- **Tests:** the two above, plus the existing org-scope suites, run with
  `DB_RLS=false` (unchanged).

## 8. Review gates

- **R1-R4:** an Opus reviewer runs once per wave on the squashed, green wave
  range (`git diff <wave-start>..HEAD`). It grades each task against its spec
  criteria and runs the instruments it cites. A finding with no tool output is
  dropped.
- **Attack reviews:** an Opus reviewer runs `.ai/skills/attack-review` on T03
  (A2), T09 (A6), T10 and T11 (A7), T12 (M1), T15 (M4), T19 (M8) and T16
  (M5). It does this inside the same wave review, one reviewer session per
  wave.
- **Fixes:** a fix goes to a fresh Sonnet worker as a written follow-up.
- **Escalation:** if the same point fails twice, that piece moves to Opus and
  the report says so.

## 9. Final verification wave (V)

Run by the integrator, Sonnet, with Opus for the final review. All of it runs
outside the sandbox where browsers or `.claude/skills` are involved.

1. `php artisan migrate` (dev), then `bin/check-migrations --strict`.
2. The database-design gap query (Boost `database-query`), which must return
   0 rows.
3. `COMPOSER_PROCESS_TIMEOUT=0 composer verify`, the full gate. It includes
   `--exactly=100.0`.
4. `composer test:a11y` and `vendor/bin/pest tests/Browser --compact`, run
   outside the sandbox. This covers the new pages: admin settings, admin
   waitlist, waitlist, organization security, support access, archived,
   exports, the AI proposals pages, the help drawer and the logo form.
5. `composer test:sqlite`, `composer test:mutate`, and
   `vendor/bin/pest tests/Feature/Console/InstallWizardPruneTest.php`.
6. `DB_RLS=true` run of `tests/Feature/RowSecurityTest.php` against a
   non-owner role (T16).
7. Wiki pages for every changed `code_refs` (`rg -l '<path>' wiki`, then
   `composer test:wiki`):
   - new pages: platform settings, signup modes, support access, network
     policy, archive, audit chain, org export, RLS, remote MCP, help drawer
   - `FEATURES.md`: no writing, because tasks wrote their own. The pass
     reviews the appended paragraphs for tone and decides whether any area
     deserves its own `###` heading (a new feature page, plus a
     `ui.site.section_titles` nl entry).
   - `SECURITY.md` (webhook headers and the support-access model)
8. `bin/recheck-status`, then an Opus review of the whole range (`git diff
   <wave-1-start>..HEAD --stat` plus the security-sensitive files), then a
   push (`COMPOSER_PROCESS_TIMEOUT=0 git push`).

## 10. Open questions (only those that block a design)

**Owner answers, 2026-12-21 (Wave 0 closed):** section 5 schema approved as written. Q1: separate `ai_credit_reservations` table. Q2: any platform staff member may use a support-access grant. Q4: IP allowlist covers web, `/api/v1` and remote MCP with no exemption. Q5: all three deviations accepted (local worktree branches, specs as contracts, `composer test:fast` after each wave). Worker count approved.

- **Q1, M2 storage.** The brief says to reserve on `ai_credit_ledger`. The
  plan uses a separate `ai_credit_reservations` table (5.3), for three
  reasons:
  - `ai_credit_ledger.reference_id` is a uuid, but `run_id` is
    `string(64)` (`2026_11_14_173854_…:14`).
  - `AiQuota::spentThisMonthMicros()` sums `delta_micros < 0`. A
    reservation row plus its release row would count as spend unless every
    reader learns reason codes.
  - The ledger is append-only, so the balance members see would move with
    every run.

  If you choose the ledger, ledger rows get `reason` values `ai.reserve` and
  `ai.release`, `reference_type 'ai_run'`, and a new nullable
  `run_id string(64)` column. **Which one?**
- **Q2, support-access scope.** Can one grant be used by any platform staff
  member (the plan's assumption), or only by a named staff user? A named user
  adds `grantee_user_id` to 5.4.
- **Q3:** answered. M9 reads the public developer docs at `/docs` (`a60ec91`).
- **Q4, the IP allowlist's reach.** The plan applies it to web, `/api/v1`
  and the remote MCP endpoint, and does not exempt super-admins. Confirm
  this, or exempt the API.
- **Q5, the process deviations.** Three deviations need a yes or a veto:
  - local worktree branches (section 3)
  - spec-as-contract with no per-task auditor (section 2)
  - a per-wave `composer test:fast`

## 11. Estimates

- **Workers:**
  - 21 Sonnet build workers (6 + 6 + 5 + 4)
  - 4 integrator sessions plus 1 in wave V (Sonnet)
  - 4 wave reviewers plus 1 final reviewer (Opus)

  That is **about 35 sessions, over the limit of 6, so it needs the owner's
  yes**. Concurrency is never above 6.
- **Wall clock:**
  - Per wave: about 5 min of worktree setup, 45-90 min of build (high effort
    at the top end), about 30-45 min of serial merge and recheck, and about
    20 min of review. That is about 2-2.5 h per wave.
  - Four waves come to about 8-10 h. Wave V takes about 1.5-2 h, because
    `composer verify` takes about 3 min and browser tests, mutation and wiki
    run around it.
  - The total is about **10-12 h**, spread over two sittings.
- **Cost (rough, not measured):**
  - Sonnet builds: about $4-10 per task, so about $90-200.
  - Integrators: about $20-40.
  - Opus reviews: about $10-25 each, so about $50-125.
  - The total is about **$160-365**. The budget brake (`hooks/budget-brake.py`)
    still applies, and a raise needs your yes in the conversation.
- **Biggest risks:**
  1. **M5 RLS** is the riskiest:
     - The test database user is very likely a superuser, so RLS is
       bypassed everywhere except the dedicated probe test. Coverage looks
       complete while proving little.
     - The 14 `withoutOrganizationScope` sites, plus queued and scheduled
       commands (`audit:prune`, the purges), silently see zero rows if one
       is missed. That fails closed, but quietly.
     - Session GUCs break under a transaction-mode pooler (pgbouncer).
     - Migrations must run as the owner role.
     - The runtime role can call `set_config('app.rls_bypass','on')` itself.
       RLS therefore catches a forgotten scope. It does **not** stop SQL
       injection.
     - The migration enumerates tables once. Every later org table calls the
       helper `RowSecurity::policyFor($table)` that T16 ships, in its own
       create migration. The convention test fails any `organization_id`
       table that has no policy.

     The plan ships it off by default and leaves it last.
  2. **The audit chain** serialises audit writes per organization through
     one locked row. It is fine for this kit's volume. A high-write org would
     need batching later. Note that as a `Known limit:` in code.
  3. **Merge friction** on `routes/web.php` and `bootstrap/app.php`. Anchors
     and merge order handle it. If a merge needs more than a trivial
     resolution, the integrator stops and asks rather than guessing.
