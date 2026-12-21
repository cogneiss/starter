---
title: AI proposals inbox
status: current
supersedes: []
code_refs:
    - app/Http/Controllers/AiProposalController.php
    - app/Resources/Definitions/AiConfirmTokenResource.php
    - app/Policies/AiConfirmTokenPolicy.php
    - app/Support/CurrentAiRun.php
    - app/Actions/CreateConfirmToken.php
    - app/Ai/Middleware/RecordAudit.php
    - app/Enums/AiProposalStatus.php
    - app/Data/AiConfirmTokenData.php
    - app/Models/AiConfirmToken.php
    - app/Data/AiProposalRunEntryData.php
    - database/migrations/2026_12_23_000200_add_run_id_to_ai_confirm_tokens_table.php
    - routes/web.php
    - tests/Feature/Ai/AiProposalInboxTest.php
updated: 2026-12-22
---

# AI proposals inbox

An agent never writes. It proposes a change, which becomes a confirm token a
person approves in the app ([[domains/ai-confirm-tokens]]). The inbox is the list
of those proposals, so a person can find one they did not act on at the time.

## What it adds

Two read routes, `ai/proposals` (`ai-proposal.index`) and `ai/proposals/{proposal}`
(`ai-proposal.show`), on the existing `AiProposalController`. Nothing in them
writes. Confirming still goes through the existing `ai-confirm.store` route and
its own permission check.

- The list is server-driven through `ListsResources` over the
  `ai-confirm-tokens` resource ([[domains/ux-list-kit]]). Its `status` filter is
  derived in the query, not stored: `AiProposalStatus` is pending (unspent, not
  expired), confirmed (spent) or expired (unspent, past expiry).
- Visibility follows `AiConfirmTokenPolicy`: a member needs `ai.view` and sees
  their own proposals; an Owner or Admin (`viewAll`) sees the organization's. The
  same two gates apply to `view`, and the organization must match the bound one.
  A token from another organization is not found (404).
- `AiConfirmTokenData` carries `can_confirm`, true only for the person the proposal
  is addressed to while it is pending. An administrator reading someone else's
  proposal sees it but cannot confirm it from the inbox.
- The show page lists the audit rows of the run that raised the proposal.

## How a proposal knows its run

Migration `add_run_id_to_ai_confirm_tokens_table` adds a nullable `run_id`
(null means the proposal came from a form block rather than an agent run).
`RecordAudit` binds the run id into the scoped `CurrentAiRun` for the length of
the run, and `CreateConfirmToken` stores it when one is bound. `CurrentAiRun` is
a scoped instance, so a queue job or an Octane request starts with none and a
proposal cannot inherit another run's id.

The run id is the same string `AiAuditLog` rows carry, which is how the show page
joins them (`AiProposalController::show`). See
[[domains/ai-kill-switch-and-reservations]] for where the run id is first minted.

Proof: `tests/Feature/Ai/AiProposalInboxTest.php` covers the run link and that
another organization's token is not found.
