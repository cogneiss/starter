---
title: AI kill switch and credit reservations
status: current
supersedes: []
code_refs:
    - app/Support/AiAvailability.php
    - app/Support/PlatformSettings.php
    - app/Ai/Middleware/EnforceQuota.php
    - app/Ai/Middleware/RecordAudit.php
    - app/Actions/ReserveAiCredits.php
    - app/Actions/SettleAiReservation.php
    - app/Console/Commands/ReleaseStaleAiReservationsCommand.php
    - app/Support/AiQuota.php
    - app/Models/AiCreditReservation.php
    - app/Enums/AiReservationStatus.php
    - app/Exceptions/AiPlatformDisabledException.php
    - app/Providers/AiServiceProvider.php
    - app/Jobs/IndexAiDocument.php
    - app/Console/Commands/AiReindexCommand.php
    - app/Resources/SyncKnowledgeIndex.php
    - app/Mcp/Concerns/ResolvesMember.php
    - app/Http/Middleware/HandleInertiaRequests.php
    - config/ai.php
    - routes/console.php
    - database/migrations/2026_12_22_000200_create_ai_credit_reservations_table.php
    - tests/Feature/Ai/AiKillSwitchTest.php
    - tests/Feature/Ai/AiBudgetReservationTest.php
    - tests/Feature/Console/ReleaseStaleAiReservationsCommandTest.php
    - todo/specs/adonis-adoption.md
updated: 2026-12-23
---

# AI kill switch and credit reservations

Two controls sit in front of every AI run: a platform-wide off switch, and a
hold on the organization's monthly budget taken before the provider is called.
Both live in `EnforceQuota`, the first middleware in the AI pipeline
([[domains/ai-metering-and-quotas]]).

## The kill switch

A platform admin turns it on in the admin settings page; it is the
`ai_kill_switch` platform setting ([[operations/ops-signup-modes]] covers the
settings store). `AiAvailability::killed()` reads it. What it does:

- `EnforceQuota` refuses the first step of every run, writes a Blocked audit row
  with the reason `ui.ai_budget.platform_disabled`, and throws
  `AiPlatformDisabledException`, which `AiServiceProvider` renders as a 503. No
  provider call is made.
- `HandleInertiaRequests` sets the `aiAssist` prop to false, so the interface
  hides the assistant.
- The embedding paths stop too: `IndexAiDocument`, `AiReindexCommand` and
  `SyncKnowledgeIndex` each check `killed()` and return without work. A
  later commit (`9e7ff36`, "kill switch stops embeddings") added these; the
  first version left them running.
- MCP calls: `ResolvesMember` throws an authorization error while it is on
  ([[domains/ai-mcp-server]]).

## Reserve, then settle

The old check read the month's spend and let the run through. Two concurrent
runs could both read the same total and both pass. The fix holds an estimate
first.

1. `EnforceQuota` calls `ReserveAiCredits` for the run id (the SDK invocation id).
2. Inside one transaction `ReserveAiCredits` locks the organization row with
   `lockForUpdate`, then `AiQuota::exceededReason()` checks the request limits and
   `spent this month + held reservations + estimate <= budget`; with the balance
   stop on, it also needs
   `balance - held - estimate >= 0`. The stop follows
   `ai.credits.enforce_balance` (`config/ai.php`); null, the shipped value, means
   it is on only when billing applies to the organization
   (`CurrentPlan::billable`, `app/Support/AiQuota.php`). If it fits, it
   inserts a `held` row in `ai_credit_reservations` with an expiry.
3. `RecordAudit` writes the real charge and, in the same transaction, calls
   `SettleAiReservation` to mark the hold `settled` on the run's last step.
4. A run that throws releases its hold (`EnforceQuota` catch block, status
   `released`). One that dies without either is released by the sweep.

`AiQuota::heldMicros()` counts only `held` rows whose `expires_at` is still in
the future, so a stale hold stops blocking budget before the sweep reaches it.
The sweep is `ai:release-stale-reservations`, scheduled every five minutes in
`routes/console.php`; it runs across organizations under `RowSecurity::bypass`.

The estimate and lifetime come from `config/ai.php`:
`quotas.reservation_micros` (env `AI_RESERVATION_MICROS`, default 250000) and
`quotas.reservation_ttl_minutes` (env `AI_RESERVATION_TTL_MINUTES`, default 15).

## Why a separate table

The brief said to reserve on the credit ledger. `todo/specs/adonis-adoption.md`
(section 10, Q1) chose `ai_credit_reservations` instead, and the owner agreed:

- `ai_credit_ledger.reference_id` is a uuid; a run id is `string(64)`.
- `AiQuota` sums negative ledger deltas as spend, so a reserve row plus a release
  row would count as spend unless every reader learned the reason codes.
- The ledger is append-only and the balance members see would move on every run.

The ledger is unchanged and still records only real charges.

## Proof

`tests/Feature/Ai/AiBudgetReservationTest.php` includes the concurrency case,
two reservations whose sum crosses the budget with the second refused.
`AiKillSwitchTest.php` covers the refusal and the hidden UI, and
`ReleaseStaleAiReservationsCommandTest.php` the sweep.
