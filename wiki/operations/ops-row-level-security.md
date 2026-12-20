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
updated: 2026-12-21
---

# PostgreSQL row-level security

Row-level security (RLS) is an optional second wall behind the application's
organization scope ([[architecture/fail-closed-scoping]]). It is off by default
and then changes nothing. Turned on, the database itself refuses to return or
write another organization's rows even if a query forgets its scope.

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
null never matches, so those rows (the audit log's platform entries, for one) are
visible only under the bypass. Tables without the column, such as `organizations`,
`users` and Spatie's `team_id` tables, are not covered.

### Tables added later

The migration lists tables once, when it runs. A table created by a later
migration gets no policy from it. The convention test
`RowSecurityConventionTest` reads the catalog and fails any `organization_id`
table that lacks `organization_isolation` with RLS enabled, so the omission is
caught. The spec planned a `RowSecurity::policyFor($table)` helper for new
migrations; it does not exist in `app/Support/RowSecurity.php`. How a new table's
migration should add its policy is therefore not documented beyond copying the
statements above.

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
that the bypass setting shows every organization, and that nothing happens while
RLS is off.

## How the app keeps the setting in step

`OrganizationContext::set()`, `forget()` and `runAs()` call
`RowSecurity::sync($organization)`, which sets `app.organization_id` (empty
string when nothing is bound). `runAs()` restores the previous organization in a
`finally`, so a throw cannot leak a tenant. With nothing bound and no bypass a
query returns zero rows: fail-closed, matching `ORGANIZATIONS_STRICT`. The
queue middleware `WithOrganizationContext` wraps a job in `runAs()`, so the
`finally` restores the previous setting when the job ends
(`app/Queue/Middleware/WithOrganizationContext.php`). No test here exercises that.

## What `RowSecurity::bypass` is for

`bypass(Closure)` sets `app.rls_bypass` to `on` for the duration of the closure
and back to `off` afterwards, even if the closure throws. Nested calls keep it
on until the outermost returns. It marks a deliberate cross-organization read,
and it is the counterpart of `withoutOrganizationScope()`: with RLS on, removing
the application scope alone returns nothing, so every such site is also wrapped.
The sites that exist:

- lookups before an organization is bound: `ApiToken` finding its token by id,
  `ConsumeConfirmToken`, and `AssertRegistrationAllowed` looking for a pending
  invitation of someone registering
- scheduled and console sweeps across organizations: stale AI reservations,
  organization exports, API token and request log pruning, upload pruning,
  and the organization purge's file purgers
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
