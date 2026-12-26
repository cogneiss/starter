---
title: The audit log
status: current
supersedes: []
code_refs:
    - app/Listeners/RecordModelActivity.php
    - app/Models/Activity.php
    - app/Http/Controllers/AuditLogController.php
    - app/Console/Commands/PruneAuditLogCommand.php
    - config/audit.php
    - tests/Feature/AuditLogTest.php
    - tests/Feature/AuditRedactionTest.php
    - app/Resources/Definitions/AuditLogResource.php
    - app/Actions/AppendToAuditChain.php
    - app/Support/AuditChain/Hasher.php
    - app/Models/AuditChain.php
    - app/Console/Commands/VerifyAuditChainCommand.php
    - app/Actions/DeleteAccount.php
    - routes/console.php
    - database/migrations/2026_12_21_000200_create_audit_chains_table.php
    - database/migrations/2026_12_21_000210_add_hash_chain_to_activity_log_table.php
    - tests/Feature/AuditChainTest.php
    - tests/Feature/Console/VerifyAuditChainCommandTest.php
    - tests/Feature/Console/PruneAuditLogCommandTest.php
    - tests/Unit/Support/AuditChainHasherTest.php
    - todo/specs/adonis-adoption.md
updated: 2026-12-27
---

# The audit log

An append-only record of who did what: model writes captured by
`RecordModelActivity` off the Eloquent wildcard events, plus named actions the
application records deliberately. Rows are never updated and never edited —
corrections are new rows.

`ImpersonationLog` and `LoginHistory` keep their own tables and each bridges one
entry into this log on create; `ImpersonationLog` bridges one more when it ends
(`ended_at` changes). An impersonation entry takes the log's own organization,
and a target with no organization gets a platform-level entry with a null one.

## What a row holds

The actor, the organization, the event, the subject, and a redacted snapshot
of what changed. Redaction happens on the way in: secret-shaped attributes
(hashed tokens, webhook secrets, passwords) are stripped before the row is
written, so the log cannot leak what the models were careful not to. See
`tests/Feature/AuditRedactionTest.php` for the exact contract. During an
impersonated session the row's `properties` also carry `impersonator_id`; the
causer stays the person being impersonated.

## Reading it

Organization members with the permission read their own organization's log
through the audit page — built on the list kit, so search, filters and CSV
export come for free and stay scoped. The page is `AuditLogController`, which authorizes `viewAny` on `Activity` and
serves the list and the CSV export through the list kit. The kit's definition is
`AuditLogResource` (key `audit-log`, `app/Resources/Definitions/AuditLogResource.php`):
search on `description`; sort on `created_at`, `event` and `description`; filters
for member, event (created, updated, deleted, role_changed, exported), record type
(from `audit.models` and `audit.extra`) and a date range. Member options are the
causer ids already present in the log. Super admins see across organizations
in the admin area ([[operations/ops-admin-area]]), and those very views are
themselves audited.

`config/audit.php` has two lists: `models` for those using
`BelongsToOrganization`, and `extra` for audited models that do not.
`Announcement` is in `extra`: a null organization means a global banner, so the
model is deliberately unscoped, yet writing one is still an auditable act.
`UsageReport` (one frozen window of metered usage, [[operations/ops-billing]]) is
in `models` like every other organization-scoped model, so each attempt and
confirmation of a report is audited.

Four scoped models are left out of `models` on purpose, and
`tests/Feature/AuditLogTest.php` names them: `Activity` (auditing the log would
write entries forever), `ApiIdempotencyKey` (a replay cache swept on a schedule;
the request log records the requests), and `Media` and `Subscription`, whose keys
are bigint while `activity_log.subject_id` is a uuid morph, so neither can be an
entry's subject. Widening that column to a string would let both join the list.

`RevenueSnapshot` is in neither list: it has no organization and is written once
a day by `billing:snapshot-revenue` (`routes/console.php`), so there is no act to
audit.

## Retention

`php artisan audit:prune` deletes entries older than
`AUDIT_RETENTION_DAYS` (365 by default, and also when the value is blank or not a positive number,
`config/audit.php`). GDPR deletion
anonymises the actor on old rows rather than destroying the trail —
[[operations/ops-gdpr]].

## The hash chain

Every row is chained to the one before it, so an edit or a deletion in the
database shows up. `Activity::update()` and `delete()` throw (`app/Models/Activity.php`);
the chain is for someone who bypasses the model.

- One chain per organization plus one `platform` chain for rows with no
  organization (`AuditChain::keyFor`). Each chain has a row in `audit_chains`
  holding `head_hash`, `head_activity_id` and an anchor.
- `AppendToAuditChain` locks the chain row (`lockForUpdate`) inside the insert
  transaction, so id order within a chain is chain order. It creates the chain
  row with `insertOrIgnore` when missing.
- `hash = sha256(previous_hash + "\n" + canonical JSON of the fields)`
  (`Hasher::hash`). The fields are organization id, log name, description,
  subject type and id, event, attribute changes, properties and `created_at` (UTC,
  second precision). Canonical JSON recursively sorts object keys.
- Rows written before chaining have null hashes. Verification accepts nulls only
  before the chain's first hashed row; a null after it is reported.

### Known limit: the causer is not hashed

`DeleteAccount` nulls `causer_type` and `causer_id` on every row a deleted user
wrote, as GDPR anonymisation ([[operations/ops-gdpr]]). Hashing the causer would
make that legal rewrite look like tampering. So a rewrite of who did something
is not detected; a rewrite of what was done is. This is the `Hasher` docblock's
own `Known limit:`.

### `audit:verify`

`php artisan audit:verify {--organization=}` (daily at 00:30,
`routes/console.php`) walks each chain in id order and checks that the first
surviving row's `previous_hash` equals the chain's anchor, every hash
recomputes, and the last hash equals `head_hash`, which catches a cut-off tail. It
also fails a chain that has hashed rows but no `audit_chains` row (someone
deleted the chain record). It exits 1, names the chain and the first bad row id,
and never prints row contents. `--organization=platform` selects the platform
chain.

### Pruning keeps the chain verifiable

`audit:prune` used to delete by date. For a chained organization it now deletes
only the oldest unbroken run of expired rows and, in the same transaction, moves
the chain's anchor to the hash of the last row deleted. Before deleting it
recomputes the chain over the rows about to go; a row that no longer fits aborts
the whole run with nothing deleted. That check came from `1d7759f`, so a
tampered row cannot be pruned away to hide it.

Known limit, from the command's docblock: a backdated row (old `created_at`,
newer id) is kept until the rows before it expire.

### Cost

Writes in one organization serialise on its chain row. That is fine for this
kit's volume; a high-write organization would need batching. The spec records it
as the second-biggest risk (`todo/specs/adonis-adoption.md`, section 11).
