---
title: PostgreSQL row-level security
status: current
supersedes: []
code_refs:
    - app/Support/RowSecurity.php
    - app/Support/OrganizationContext.php
    - config/database.php
    - database/migrations/2026_12_24_000100_enable_row_level_security.php
    - tests/Feature/RowSecurityTest.php
    - tests/Unit/Support/RowSecurityProtectTableTest.php
    - tests/Feature/RowSecurityEnforcedTest.php
    - app/Console/Commands/DoctorCommand.php
    - app/Providers/AppServiceProvider.php
    - app/Support/CrossOrganizationPermissionRegistrar.php
    - app/Models/OrganizationInvitation.php
    - app/Models/SupportAccessGrant.php
    - app/Support/PurgeOrganizationExportFiles.php
    - app/Actions/DeleteAccount.php
    - app/Actions/DeleteUser.php
    - app/Console/Commands/GdprPurgeCommand.php
    - app/Console/Commands/ExpireFeatureOverridesCommand.php
    - app/Jobs/BuildGdprExport.php
    - tests/Unit/Conventions/RowSecurityConventionTest.php
    - app/Models/ApiToken.php
    - app/Actions/AssertRegistrationAllowed.php
    - app/Actions/ConsumeConfirmToken.php
    - app/Console/Commands/ReleaseStaleAiReservationsCommand.php
    - app/Console/Commands/PruneOrganizationExportsCommand.php
    - app/Http/Controllers/Admin/AdminResourceController.php
    - app/Actions/SummarizeAiUsage.php
    - app/Actions/SummarizeApiUsage.php
    - app/Queue/Middleware/WithOrganizationContext.php
    - app/Console/Commands/PruneUploadsCommand.php
    - app/Support/PurgeTempUploadFiles.php
    - todo/specs/adonis-adoption.md
updated: 2026-12-26
---

# PostgreSQL row-level security

Row-level security (RLS) is an optional second wall behind the application's
organization scope ([[architecture/fail-closed-scoping]]). It is off by default.
The policies exist in the database either way, so "off" does not mean "nothing
changes": a role subject to them sees no scoped rows unless RLS is on and
`RowSecurity` binds the organization. With it off the app must connect as the
table owner (or a `BYPASSRLS` role). Turned on, the database itself refuses to
return or write another organization's rows even if a query forgets its scope.
`php artisan app:doctor` runs a "Row-level security role" check
(`app/Console/Commands/DoctorCommand.php`) that fails when the role and the flag
disagree, in either direction.

It is defence in depth for a forgotten `where`, not a defence against SQL
injection: the application's own role can call `set_config` itself, so an
attacker who can run arbitrary SQL can switch the bypass on
(`todo/specs/adonis-adoption.md`, section 11, risk 1).

## What the migration does

`2026_12_24_000100_enable_row_level_security.php` runs on PostgreSQL only; on
SQLite and MySQL it returns at once. It reads `information_schema` for every
base table in the current schema with an `organization_id` column, and on each:

- `ALTER TABLE ... ENABLE ROW LEVEL SECURITY` (not `FORCE`, so the table owner
  and therefore migrations are unaffected)
- a policy `organization_isolation` whose `USING` and `WITH CHECK` are
  `organization_id = NULLIF(current_setting('app.organization_id', true), '')::uuid
  OR current_setting('app.rls_bypass', true) = 'on'`

`down()` drops the policies and disables RLS. A row whose `organization_id` is
null never matches `organization_isolation`, so it is visible only under the
bypass, except where a second policy named `platform_rows` says what a null means:

- `activity_log`, `announcements`, `audit_chains` and `impersonation_logs`: a null
  is a platform row, readable and writable with nothing bound.
- `agent_conversations` and `notifications`: a null is a row raised outside any
  organization. An insert policy lets it be written with nothing bound; it is read
  only under bypass.
- any other nullable table (`roles`) stays strict: a null row there is a mistake.

`organization_memberships` is excluded on purpose. It is the join table the
organization switcher, the archived list and restore, the next-organization pick
when leaving or archiving, the last-owner guard, invitation acceptance and the
GDPR export all read across organizations, its model has no tenant scope, and
every query on it already names a user or an organization. A policy there broke
all of those, so the migration's `EXCLUDED` list leaves it out and
`RowSecurityConventionTest` holds the exclusion. Tables without an
`organization_id` column, such as `organizations`, `users` and Spatie's
`team_id` tables, are not covered either.

### Tables added later

The migration lists tables once, when it runs. A table created by a later
migration gets no policy from it. The convention test
`RowSecurityConventionTest` reads the catalog and fails any `organization_id`
table that lacks `organization_isolation` with RLS enabled, so the omission is
caught. It also fails a nullable table nobody has decided a null for, and a
policed table whose model has no organization scope unless the test names it with
a reason.

A create migration for a table with an `organization_id` column ends with
`RowSecurity::protectTable('<table>')` and its `down()` calls
`RowSecurity::unprotectTable('<table>')` before the table is dropped
(`app/Support/RowSecurity.php`). `protectTable` runs the same three statements as
the migration, for one table: `ENABLE ROW LEVEL SECURITY`, `DROP POLICY IF EXISTS`
and `CREATE POLICY organization_isolation`. It is idempotent, PostgreSQL only
(a no-op elsewhere) and independent of `DB_RLS`. The name is checked against
`information_schema.tables` in the current schema before it is quoted into a
statement, and an unknown name throws `InvalidArgumentException`
(`tests/Unit/Support/RowSecurityProtectTableTest.php`). It covers the
`organization_isolation` policy only: a nullable table that needs the
`platform_rows` policy still adds it by hand.

## Operator setup

Everything below is the setup the repo's config and tests imply. Where the repo
does not say, this page says so.

1. **Two roles.** The table owner runs migrations. The application connects as a
   different role that owns nothing and has no `BYPASSRLS`. A superuser or the
   owner bypasses the policies silently.
2. **`pgsql_owner` connection** (`config/database.php`). It reuses the `pgsql`
   host and database but takes `DB_OWNER_USERNAME` and `DB_OWNER_PASSWORD`
   (falling back to `DB_USERNAME` and `DB_PASSWORD`), or `DB_OWNER_URL`. Migrate
   with `php artisan migrate --database=pgsql_owner`.
3. **`rls.enabled`** (`config('database.rls.enabled')`, env `DB_RLS`, default
   false). Set it true in the environment of the web, queue and scheduler
   processes. `RowSecurity` does nothing unless this is true and the driver is
   `pgsql`.
4. **The runtime role's privileges** (ordinary table grants, default privileges
   for tables the owner creates later): not documented in the repo.

Connection pooling matters. The settings are session-level
(`set_config(..., false)`), so a pooler that shares one session between requests,
such as pgbouncer in transaction mode, needs `sync()` on every checkout. The
default PHP-FPM and queue-worker setup holds one connection per process
(`RowSecurity` docblock, a `Known limit:`).

### The `starter_rls_probe` test role

The test database user is very likely a superuser, which bypasses RLS and would
make a feature test pass while proving nothing. So `tests/Feature/RowSecurityTest.php`
(group `pgsql`) takes on a role that owns nothing, `starter_rls_probe`, with
`SET LOCAL ROLE` inside the test transaction (which also rolls back the grants it
makes). The role is cluster-wide. The test creates it when the database user may
and otherwise skips with these instructions, run once as a superuser:

```sql
CREATE ROLE starter_rls_probe NOLOGIN;
GRANT starter_rls_probe TO <test user>;
```

The test user must be a member of the role (`pg_has_role`). The tests assert that
another organization's row is not returned, that nothing is returned when no
organization is bound, that an insert for another organization fails `WITH CHECK`,
that the bypass setting shows every organization, and that `RowSecurity` sets
nothing while RLS is off.

`tests/Feature/RowSecurityEnforcedTest.php` holds the application on top of the
policy, with every query running as that role and `DB_RLS` on: the dashboard
binding, organization creation, platform audit writes, the switcher, archived
list and restore, leaving, deleting an account, accepting an invitation, the GDPR
export, the `app:doctor` role check in all four combinations, and the session
settings after a rollback or a failed job.

## How the app keeps the setting in step

`OrganizationContext::set()`, `forget()` and `runAs()` call
`RowSecurity::sync($organization)`, which sets `app.organization_id` (empty
string when nothing is bound). `runAs()` restores the previous organization in a
`finally`, so a throw cannot leak a tenant. With nothing bound and no bypass a
query returns zero rows: fail-closed, matching `ORGANIZATIONS_STRICT`. The
queue middleware `WithOrganizationContext` wraps a job in `runAs()`, so the
`finally` restores the previous setting when the job ends
(`app/Queue/Middleware/WithOrganizationContext.php`).

Two listeners in `app/Providers/AppServiceProvider.php` repair the session after
the fact. When a job ends, `RowSecurity::reset()` clears a bypass it left on and
puts the organization back (a `sync` job inside a request only resyncs, keeping
its own). When a transaction rolls back, `RowSecurity::resync()` runs, because
PostgreSQL reverts a `set_config` made inside the rolled-back transaction and the
database would otherwise disagree with PHP. `RowSecurityEnforcedTest` covers the
cleared bypass ("clears a bypass a failed job left on") and both rollback cases.

Spatie's permission map is cached once for all organizations. Read with one
organization bound, it would hold only that organization's roles, so
`CrossOrganizationPermissionRegistrar` loads it under bypass and
`AppServiceProvider::boot()` binds it in place of the package's registrar.

## What `RowSecurity::bypass` is for

`bypass(Closure)` sets `app.rls_bypass` to `on` for the duration of the closure
and back to `off` afterwards, even if the closure throws. Nested calls keep it
on until the outermost returns. It marks a deliberate cross-organization read,
and it is the counterpart of `withoutOrganizationScope()`: with RLS on, removing
the application scope alone returns nothing, so every such site is also wrapped.
The sites that exist:

- lookups before an organization is bound: `ApiToken` finding its token by id,
  `ConsumeConfirmToken`, `AssertRegistrationAllowed` looking for a pending
  invitation of someone registering, `OrganizationInvitation::findByToken`, and
  `SupportAccessGrant::activeFor`
- a person's rows across every organization: `DeleteAccount`, `DeleteUser`,
  `GdprPurgeCommand` and the `BuildGdprExport` job
- scheduled and console sweeps across organizations: stale AI reservations,
  organization exports, API token and request log pruning, upload pruning,
  expired feature overrides (`ExpireFeatureOverridesCommand`), and the
  organization purge's file purgers (`PurgeOrganizationExportFiles`,
  `PurgeTempUploadFiles`)
- platform admin screens (`AdminResourceController`, `AdminResources`) and
  platform-wide usage summaries

A new `withoutOrganizationScope()` call that skips `bypass` fails quietly under
RLS: it returns no rows. Treat the pairing as a rule.

## Why optional and last

The spec shipped it off by default and merged it last because it is the riskiest
task: coverage can look complete while proving little (the superuser problem
above), a missed `withoutOrganizationScope` site fails quietly, session settings
break under transaction-mode pooling, and migrations must run as the owner.

Whether `DemoSeeder` works with RLS on is not documented.
