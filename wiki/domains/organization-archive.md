---
title: Archiving, restoring and purging organizations
status: current
supersedes: []
code_refs:
    - app/Actions/ArchiveOrganization.php
    - app/Actions/RestoreOrganization.php
    - app/Console/Commands/PurgeArchivedOrganizationsCommand.php
    - app/Contracts/PurgesOrganizationFiles.php
    - app/Http/Controllers/ArchivedOrganizationController.php
    - app/Http/Controllers/OrganizationController.php
    - app/Policies/OrganizationPolicy.php
    - app/Support/PurgeTempUploadFiles.php
    - app/Support/PurgeOrganizationLogo.php
    - app/Support/PurgeOrganizationMedia.php
    - app/Support/PurgeOrganizationExportFiles.php
    - config/organizations.php
    - routes/web.php
    - routes/console.php
    - tests/Feature/OrganizationArchiveTest.php
    - tests/Feature/Console/PurgeArchivedOrganizationsCommandTest.php
updated: 2026-12-21
---

# Archiving, restoring and purging organizations

Deleting an organization is a three-step lifecycle. There is no new column:
archive is the existing soft delete (`deleted_at`).

## Archive

`DELETE settings/organization` (`organization.destroy`) needs the
`organization.delete` permission and a fresh password confirmation. It calls
`ArchiveOrganization`, which refuses a personal organization and, in one
transaction, moves every user whose `current_organization_id` is this
organization to their next active organization (or null) before soft-deleting
it. Slugs stay taken while archived (see [[domains/reserved-slugs]]).

## Restore

`organization-archived.index` and `organization-archived.update` sit outside the
`organization` route group, because the person may have nothing bound.
`ArchivedOrganizationController::restorable()` reads trashed organizations that
are still inside the retention window and that the user actively belongs to,
then the `restore` policy narrows to those where the user holds
`organization.delete`. Anything else, including a foreign or expired id, is a 404.

## Purge

`organizations:purge-archived` (daily, `routes/console.php`) force-deletes
organizations archived longer than `organizations.archive_retention_days` (30)
and lets the database cascades remove the rows. Before each delete it runs every
class in `organizations.file_purgers`, because a cascade clears rows and never
files on disk.

That list is the extension point: a feature that stores bytes for an
organization implements `PurgesOrganizationFiles` and adds itself to the config.
Three are registered: `PurgeTempUploadFiles`, `PurgeOrganizationLogo` and
`PurgeOrganizationExportFiles`. A class that does not implement the interface
throws. The command is deliberately cross-organization; the window is a
platform rule, not a tenant's choice.

Proof: `OrganizationArchiveTest.php` covers non-owner 403, foreign 404 and
restore past the window; `PurgeArchivedOrganizationsCommandTest.php` covers
purge leaving other organizations alone.
