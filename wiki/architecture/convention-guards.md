---
title: Convention guards G1, G4 and G5
status: current
supersedes: []
code_refs:
    - tests/Unit/Conventions/ConventionTest.php
    - config/conventions.php
    - tests/Unit/Conventions/RawSqlConventionTest.php
updated: 2026-12-27
---

# Convention guards G1, G4 and G5

Three architecture tests in `tests/Unit/Conventions/ConventionTest.php` fail the
build when a new file skips a convention.

| Guard | Requires                                                                                              |
| ----- | ----------------------------------------------------------------------------------------------------- |
| G1    | every model in `app/Models` has a factory                                                             |
| G4    | every class in `app/Data` carries `#[TypeScript]`, and so does every `dataClass()` an adapter returns |
| G5    | every model has a resource adapter                                                                    |

Each guard exists because its failure is silent otherwise. A model with no
factory means the next test that needs one hand-builds a row and drifts from the
schema. A Data class with no `#[TypeScript]` never reaches the generated types, so
the page importing it types the payload as whatever the author assumed. A model
with no adapter cannot produce a URL, which is where the frontend `switch` comes
back.

## Exceptions carry a reason, not a checkbox

`config/conventions.php` is keyed by class with a reason string as the value:

```php
'models_without_factory' => [
    Role::class => 'Spatie permission role, written by RoleTemplateSeeder rather than by a factory.',
],
```

The shape is the point. A flat list of exempt class names tells a reviewer
nothing, so a stale entry survives forever. A reason string is readable in the
diff, and an entry whose reason no longer holds is obvious.

`non_resource_models` currently exempts `FeatureOverride` and `Role` as _pending
resource adapter_, and `ImpersonationLog`, `LoginHistory`, `RoleTemplate` and
`SocialAccount` as models a user never navigates to. Two of those reasons are
temporary and say so.

The AI layer added four more, and each reason names what reads the table instead
of a resource page: `AiAuditLog` is reported in aggregate by `php artisan
ai:usage`, `AiCreditLedgerEntry` is summed for a balance,
`AiDocument` is reached only through a retrieval tool
([[domains/ai-retrieval]]), and `AiMemory` is read into one person's own prompt
([[domains/ai-memory]]). None of the four has a URL, which is exactly the claim
G5 makes you write down. Giving one an adapter later means deleting its line
here, and the deletion is the review.

The UX layer added five more, and each reason names how the table is reached
instead: `ImportBatch` has its own progress page, `ImportRow` is reached only
through its batch, `TempUpload` is replaced by whatever it becomes,
`OnboardingProgress` is one person's decision to skip the checklist read by the
gate, and `SavedSearch` is one person's kept views offered by the list itself
([[domains/ux-filters-and-saved-searches]]). None of them is a record anybody
navigates to.

`Announcement` joined `non_resource_models` with the reason that it is a platform
banner written on one admin form and shown in the app shell, never listed or
linked as a record (`config/conventions.php`). `RevenueSnapshot` joined it the
same way: one day of platform revenue with no organization, written by
`billing:snapshot-revenue` and charted on one admin page.

The platform ops layer added four more, again named by where the table is
actually read: `ApiToken` and `ApiRequestLog` surface only on their own
settings and usage pages ([[operations/ops-api-tokens]],
[[operations/ops-usage-and-limits]]), and `WebhookDelivery` and
`WebhookEndpoint` are managed on the webhooks settings page
([[operations/ops-webhooks]]). Same shape, same reason: nothing here has a
list of its own.

## The rule around them

Add the exception; never weaken the guard. Each failure message names the exact
command that fixes it — usually `php artisan app:make-resource <Name>` for G5.

Precognition on form routes is now enforced too, but not from here: the check
has to walk the router rather than the filesystem, so it lives in
`tests/Feature/PrecognitionParityTest.php` — see
[[domains/ux-forms-precognition]].

## Raw SQL is never built from parts

`tests/Unit/Conventions/RawSqlConventionTest.php` parses every PHP file under
`app`, `bootstrap`, `config`, `database` and `routes` with nikic/php-parser and
fails when a raw SQL call (`DB::select`, `statement`, `raw`, `whereRaw`,
`selectRaw`, `orderByRaw` and the rest) gets query text that is concatenated,
interpolated or `sprintf`-ed with a non-literal. Bindings arrays are fine. A bare
variable is not flagged and neither is a string built on an earlier line, so the
guard is a floor, not a proof. `tests/Fixtures/RawSql/injectable-queries.php.txt`
holds the planted bad calls that show the guard fires.

## Guards added with the platform features

- `non_resource_models` gained six entries, each naming how the table is reached:
  `AiCreditReservation` (summed by `AiQuota`), `AuditChain` (read by
  `audit:verify`), `PlatformSetting`, `WaitlistEntry`, `OrganizationExport` and
  `SupportAccessGrant`, each shown on its own page and never listed as a record
  (`config/conventions.php`).
- `UsageReport` joined `non_resource_models` too: a frozen window of metered
  usage, sent by `billing:report-usage` and never listed or linked
  (`config/conventions.php`, [[operations/ops-billing]]).
- `ux_token_exemptions` in the same file is the exemption list for the hex and
  duration test ([[domains/ux-convention-tests]]).
- Instruction files and `.mcp.json` have their own test
  ([[architecture/instruction-integrity]]), the table-policy convention test
  guards row-level security ([[operations/ops-row-level-security]]), and agent
  docs are linted for stale paths ([[operations/doc-reference-lint]]).
