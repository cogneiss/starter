---
title: Bulk import and temporary uploads
status: current
supersedes: []
code_refs:
    - app/Imports/ImportContract.php
    - app/Imports/ImportRegistry.php
    - app/Imports/ImportRunner.php
    - app/Imports/OrganizationInvitationImport.php
    - app/Models/ImportBatch.php
    - app/Models/ImportRow.php
    - app/Models/TempUpload.php
    - app/Actions/PromoteTempUpload.php
    - app/Jobs/ParseImportBatch.php
    - app/Jobs/ScanTempUpload.php
    - app/Support/Scanners/ClamAvScanner.php
    - app/Support/Scanners/NullScanner.php
    - app/Console/Commands/PruneUploadsCommand.php
    - config/uploads.php
    - app/Policies/ImportBatchPolicy.php
    - app/Policies/TempUploadPolicy.php
    - database/migrations/2026_08_30_100000_create_imports_and_temp_uploads_tables.php
    - tests/Feature/Import/ImportPerRecordPolicyMixedBatchTest.php
    - tests/Feature/Import/TempUploadPromoteBlockedUnscannedTest.php
    - tests/Feature/TempUploadScopeTest.php
    - tests/Feature/TempUploadNotDirectlyDownloadableTest.php
    - tests/Feature/PruneUploadsTest.php
    - tests/Mutations/phase13-policy.patch
    - app/Contracts/FileScanner.php
    - app/Http/Controllers/ImportController.php
    - app/Http/Controllers/ImportDownloadController.php
    - app/Http/Controllers/ImportRetryController.php
    - app/Http/Controllers/ImportTemplateController.php
    - app/Http/Controllers/ImportErrorReportController.php
    - app/Support/Spreadsheets/SpreadsheetRows.php
    - app/Support/Spreadsheets/SpreadsheetWriter.php
    - app/Exceptions/UnreadableSpreadsheet.php
    - resources/js/hooks/use-poll-while.ts
    - resources/js/components/file-drop-zone.tsx
updated: 2026-12-26
---

# Bulk import and temporary uploads

Someone uploads a spreadsheet, sees what will happen, and the rows are created
one at a time under the same rules a single-record form would apply. Nothing
about the file being large changes who may do what.

## The registry is a written list

`App\Imports\ImportRegistry` names its imports explicitly rather than scanning a
directory. Every other registry in this kit discovers its members, and this one
is the exception on purpose: **imports write**. A class that appears in a
directory should not thereby gain the ability to create records in bulk.

An `ImportContract` declares its columns, and the downloadable template is
generated from that declaration, so the template a person fills in cannot drift
from the columns the parser reads.

## Every row is authorized

`ImportRunner::runRow()` calls `authorizeRow()` for each row. A mixed batch is
the case that matters: rows the person may create are created, rows they may not
are recorded as failures with a reason, and the batch continues.
`tests/Feature/Import/ImportPerRecordPolicyMixedBatchTest.php` covers exactly
that, and `tests/Mutations/phase13-policy.patch` disables the check to prove the
test is what is holding the line:

```bash
bin/prove-control.sh phase13-policy ImportPerRecordPolicyMixedBatch
```

The runner never rethrows. One bad row is a message on that row, not a dead
batch and not a rollback of the rows that already worked. Failed rows are
retryable once the file is fixed.

## The five controllers

`App\Http\Controllers\ImportController` has three actions. `create` and `store`
both call `Gate::authorize('imports.run')`. `store` validates a `csv` or `txt`
file no larger than `uploads.max_kb` (10240 KB by default), writes it to the
`uploads.disk` disk (`temp-uploads`), records a
`TempUpload` (expiry from `uploads.ttl_hours`) and an `ImportBatch`, then
dispatches `ScanTempUpload` and `ParseImportBatch` and redirects to the batch.
The request never opens the file. `show` finds the batch through
`ImportBatch::ownedBy()` and lists the failed rows by line number with their
errors.

`ImportRetryController` finds the batch the same way and dispatches
`ParseImportBatch` with `onlyFailures: true`, so only the failed lines run again
against the rows already stored. A corrected file is a new upload instead.
`ImportTemplateController` streams a one-line CSV header from the import's
`columns()`, the same list the parser reads. `ImportDownloadController` returns
the uploaded bytes, but its query adds `whereNotNull('promoted_at')`, so an
upload still in quarantine is not found. `ImportErrorReportController` (route
`import.errors`) returns the failed rows as an `.xlsx` file: the import's own
columns first and in order, then the line number and the reasons. It is built
from the stored rows alone, because the upload may already be pruned, and it
answers 404 when the batch has no failed row. Fix the cells and upload the file
as it is: the parser maps by position and ignores the extra columns.

`App\Contracts\FileScanner` is the scanner interface: `scan()` returns
`FileScanner::CLEAN` or `FileScanner::INFECTED`, and `describe()` is what
`app:doctor` prints. Its comment names `ScanTempUpload` as the only caller, so a
scan never happens inside a request. `AppServiceProvider` binds it from
`config/uploads.php`.

## Parsing happens on the queue

`App\Support\Spreadsheets\SpreadsheetRows` reads the file one row at a time.
It decides CSV or xlsx from the first four bytes (the zip signature), never from
the name, and reads xlsx with `openspout/openspout`. An xlsx file is first
checked for its inflated size against `uploads.max_expanded_mb` (200), so a
small zip cannot expand into a large one. A file that cannot be read, or that
holds more than `uploads.max_rows` (100000) rows, ends the batch with status
`unreadable` and leaves no rows (`app/Exceptions/UnreadableSpreadsheet.php`,
`app/Jobs/ParseImportBatch.php`).

`ParseImportBatch` does not read an upload the scanner has not reached: it
releases itself for 10 seconds and tries again for up to 30 minutes. An upload
the scanner refuses ends the batch as `rejected`. If the worker gives up,
`failed()` moves a still-pending batch to `failed`, so the page stops polling.
A retry (`onlyFailures: true`) runs the failed and the still-pending rows.

`import/show` and the organization exports page reload their props every 2.5
seconds while a job is pending (`resources/js/hooks/use-poll-while.ts`). It is
polling, not broadcasting, so it needs no realtime key. The upload form uses
`resources/js/components/file-drop-zone.tsx`: drop or pick a file, with the same
size and type checks the server repeats.

`ParseImportBatch` is dispatched with the organization bound to it
(`WithOrganizationContext`), so a job that runs minutes later on another machine
resolves the same tenant the request did —
`tests/Feature/ImportJobRebindsOrganizationTest.php`.

## Uploads are quarantined until scanned

A file arrives as a `TempUpload`: stored on a private disk, owned by
`(organization, user)`, and reachable by no URL of its own
(`tests/Feature/TempUploadNotDirectlyDownloadableTest.php`). `ScanTempUpload`
runs on the queue and writes a verdict.

`App\Actions\PromoteTempUpload` refuses anything whose `scan_result` is not
`FileScanner::CLEAN`. **An unscanned upload is refused exactly like an infected
one** — a missing verdict is not permission to proceed, and the file is not read
while the scanner has not reached it.

Which scanner runs is `config/uploads.php`: `null` accepts everything and says
so, `clamav` shells out to a real one. Point `UPLOAD_SCANNER` at `clamav`
anywhere that takes files from people you do not know.

Unpromoted uploads expire after `UPLOAD_TTL_HOURS` (24 by default, and also when the
value is blank or not a positive number, `config/uploads.php`):

```bash
php artisan uploads:prune
```

Row and file are deleted in the same pass — a row without its file leaves bytes
on disk forever, a file without its row leaves a record pointing at nothing. The
command runs across every organization, because expiry is housekeeping rather
than a tenant's decision, which is why it is scheduled and not reachable from a
request.

## Scoping

Batches, rows and uploads are all found through `(organization, user)` at the
query level. A colleague's batch in your own organization is as absent as
another tenant's, so both answer 404 — see
`tests/Feature/TempUploadScopeTest.php`.

## Related

- [[domains/ux-list-kit]] — the export half of the same round trip
- [[domains/multi-tenancy]] — the scope these lookups start from
- [[operations/runtime]] — where the parse and scan jobs run

`uploads:prune` runs its cross-organization sweep inside `RowSecurity::bypass`
([[operations/ops-row-level-security]]). The organization logo reuses this
quarantine path end to end ([[domains/organization-logo]]).
The media library takes files from the same path and from nowhere else ([[domains/media-library]]).
