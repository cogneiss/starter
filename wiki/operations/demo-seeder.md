---
title: Demo seeder
status: current
supersedes: []
code_refs:
    - database/seeders/DemoSeeder.php
    - tests/Feature/DemoSeederTest.php
    - app/Actions/CreateUser.php
    - app/Console/Commands/VerifyAuditChainCommand.php
updated: 2026-12-21
---

# Demo seeder

`database/seeders/DemoSeeder.php` fills a local database with believable data so
a screen has something to show. Run it with:

```bash
php artisan db:seed --class=DemoSeeder
```

## What it builds

Three organizations (Acme, Globex, Initech) with 4, 6 and 3 members, one pending
invitation each, two saved searches for each owner, a 5,000,000 micro AI credit
grant, and, on the first organization, a 24-hour support-access grant. Acme gets a
brand palette; Globex gets an IP allowlist (203.0.113.0/24, a documentation
range) and a 30-minute idle timeout. Three waitlist entries are created, one
approved, one rejected and one pending. It prints every sign-in email at the
end; the password is `password`.

Everything goes through the same actions the app uses (`CreateUser`,
`CreateOrganization`, invitations, `GrantSupportAccess`, `JoinWaitlist` and so
on), so the audit rows are real and the hash chain is valid. `audit:verify` passes
afterwards, which `tests/Feature/DemoSeederTest.php` asserts
([[operations/ops-audit-log]]). No API tokens or webhook secrets are created.
Mail is switched to the `array` driver for the run, so invitations and waitlist
approvals send nothing.

## Guards

- It throws a `RuntimeException` in production and writes nothing.
- It is not idempotent by default. If any `demo-%@example.com` user exists it
  refuses, unless `DEMO_RESET=1` is set.

### `DEMO_RESET=1`

With the flag the seeder first deletes the demo users, the waitlist rows with
`demo-waitlist-%` addresses and every organization only demo users belong to,
together with that organization's audit rows and its `audit_chains` row.

That last part is deliberate. The demo data is disposable, so dropping the chain
whole is simpler than leaving a chain with its rows cut out. It is the only place
the kit deletes audit rows outside `audit:prune`, and it is limited to
organizations that no real user belongs to. Never set the flag on a database that
holds real data.

```bash
DEMO_RESET=1 php artisan db:seed --class=DemoSeeder
```
