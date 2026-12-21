---
title: Organization data export
status: current
supersedes: []
code_refs:
    - app/Actions/RequestOrganizationExport.php
    - app/Jobs/BuildOrganizationExport.php
    - app/Support/OrganizationExportManifest.php
    - app/Support/OrganizationAccessExport.php
    - app/Models/OrganizationExport.php
    - app/Enums/OrganizationExportStatus.php
    - app/Http/Controllers/OrganizationExportController.php
    - app/Http/Controllers/OrganizationExportDownloadController.php
    - app/Policies/OrganizationExportPolicy.php
    - app/Data/OrganizationExportData.php
    - app/Notifications/OrganizationExportReady.php
    - app/Console/Commands/PruneOrganizationExportsCommand.php
    - app/Support/PurgeOrganizationExportFiles.php
    - app/Http/Middleware/ReadOnlyWhileImpersonating.php
    - config/organizations.php
    - routes/web.php
    - routes/console.php
    - database/migrations/2026_12_23_000100_create_organization_exports_table.php
    - tests/Feature/OrganizationExportTest.php
    - tests/Feature/Console/PruneOrganizationExportsCommandTest.php
    - tests/Feature/AttackReviewRegressionsTest.php
updated: 2026-12-22
---

# Organization data export

An owner can download everything their organization owns as one zip. It is the
organization-level sibling of the personal export in [[operations/ops-gdpr]],
with the same pattern: a queued build, a signed link, an expiry.

## Who and how

The `organization.export` permission is in the Owner template only
(`RoleTemplateSeeder` removes it from Admin). `OrganizationExportPolicy` checks
it for viewing, requesting and downloading, always against the bound
organization.

`RequestOrganizationExport` locks the organization row and refuses (the
controller answers 409) while another export is `pending` or `building`, so there
is one at a time. It writes an `export.requested` audit entry and queues
`BuildOrganizationExport`. The request route is closed to impersonated sessions.

## What goes in the zip

`BuildOrganizationExport` runs inside the organization's context, so the
fail-closed scope decides which rows exist and nothing is filtered by hand
([[architecture/fail-closed-scoping]]). It writes:

- one `<table>.jsonl` per model that uses `BelongsToOrganization`.
  `OrganizationExportManifest::models()` finds them by scanning `app/Models`, so
  a new model is exported without anyone editing a list. The export's own model
  is excluded.
- `memberships.jsonl`: one row per membership (the table's columns), plus the
  member's `user_name` and `user_email` and the `roles` they hold here.
  Memberships sit outside row-level security, so
  `OrganizationAccessExport` narrows by `organization_id` itself.
- `roles.jsonl`: the organization's roles with their `permissions` names. Roles
  are team-scoped and covered by row-level security; the query still names the
  organization.
- promoted uploads and the logo
- `manifest.json` with row counts and a sha256 per file

A column is dropped when it is in the model's `$hidden` or matches the sensitive
pattern (`secret`, `password`, `signature`, `hash`, `token`, `remember_token`;
`OrganizationExportManifest::SENSITIVE_COLUMN`). The user columns are never selected as a row: only name and email are named, so
no password hash, 2FA secret or remember token can reach the file. The zip's size and checksum are
stored on the row.

## Download, expiry and failure

`OrganizationExportData` builds a 30-minute signed URL for
`organization-export.download`. `OrganizationExportDownloadController` re-checks
the policy on purpose: a link passed to someone who has since lost the
permission stops working. Another organization's id is a 404, an expired export
is a 410, and each download writes an `export.downloaded` audit entry. The ready
notification goes to the requester (`OrganizationExportReady`).

`ReadOnlyWhileImpersonating` denies the download route to impersonating staff.
That was added in `3eb0a59` after an attack review found staff could fetch the
zip through a signed link; see [[operations/ops-support-access]].

### The stale-export reaper

`organizations:prune-exports` (daily, `routes/console.php`) does two jobs across
all organizations:

1. A `ready` export past `expires_at` is expired and its file deleted. The
   window is `organizations.export_retention_days` (7).
2. An export stuck in `pending` or `building` for longer than
   `organizations.export_stale_after_minutes` (120) is marked `failed` with the
   fixed reason `organization_export.failed`.

The second job exists because a worker that dies mid-build never reaches the
job's own handling. `BuildOrganizationExport::failed()` covers a job that throws;
the reaper covers one that vanishes. Both store a fixed message key, never the
exception text, because that can carry a path or a row value.

The file also goes when its organization is purged:
`PurgeOrganizationExportFiles` is registered in `organizations.file_purgers`
([[domains/organization-archive]]).

Proof: `tests/Feature/OrganizationExportTest.php` (an organization A export holds
no organization B row, owner-only, secrets absent, checksum matches),
`PruneOrganizationExportsCommandTest.php`, `AttackReviewRegressionsTest.php`.
