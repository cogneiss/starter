---
title: Wiki index
status: current
supersedes: []
code_refs:
    - .ai/rules/index.md
    - config/boost.php
updated: 2026-12-26
---

# Wiki index

Long-form documentation for this starter kit, written for whoever reads it next —
usually an agent that has never opened these files.

Three documentation layers exist, and they do different jobs. Do not merge them:

| Layer             | Lives in                                          | Job                                                                      |
| ----------------- | ------------------------------------------------- | ------------------------------------------------------------------------ |
| Path-scoped rules | `.ai/rules/*.md`                                  | Short, imperative, loaded automatically when a matching file is touched. |
| Wiki pages        | `wiki/**`                                         | The long version: how a thing works, why it is shaped that way.          |
| Skill packs       | `.ai/skills/*/`, published to `.claude/skills/*/` | Decision procedures for one domain, loaded on demand.                    |

A rule says "do this". A wiki page says "here is the whole thing, and here is the
file that proves it". Every claim on a page names a file. Where a page is unsure,
it says the behaviour is not documented rather than guessing.

## Which layer does a new piece of guidance belong in

Answer in this order, and put it in exactly one place:

1. **Is it a constraint that must hold every time a matching file is touched?**
   A rule. `.ai/rules/`, terse and imperative, with a `paths:` glob and a row in
   `.ai/rules/index.md`. Rules are loaded automatically, so they stay short —
   anything long enough to skim is too long to be a rule. `.ai/rules/boost/` is
   generated, not hand-written: Boost renders each `@scoped([...])` block in
   `.ai/guidelines/*.blade.php` into it (`rules.scoped_guidelines` in
   `config/boost.php`, which turns it on; Boost's own default in
   `vendor/laravel/boost/config/boost.php` is off). Claude Code reads the whole tree through the
   `.claude/rules` symlink.
   `config/boost.php` also points Claude Code's rendered guidelines at `AGENTS.md`,
   which leaves `CLAUDE.md` as the one-line `@AGENTS.md` import.
2. **Is it a procedure for a task — "when you are doing X, do Y, in this order"?**
   A skill. `.ai/skills/<name>/SKILL.md`, authored here and published into the
   agent directories by `php artisan boost:install --skills`. Thirteen ship:
   `billing`, `resource-spine`, `org-access`, `testing-gates`, `ai-layer`, `ux-kit`,
   `platform-ops`, `attack-review`, `database-design`, `contract`, `deepen`,
   `outcome`, `triage-errors`. A skill is read while
   working, so it names exact commands and file paths and states the failure it
   prevents. About 150 lines is the ceiling.
3. **Is it the reasoning — why the thing is shaped this way, what was rejected?**
   A wiki page. It is the only layer with room for the alternatives that lost.

The layers cite each other rather than repeat: a rule can say "see the wiki
page", and every skill ends with the pages behind it. Duplicated guidance drifts,
and the copy that drifts is always the one being read.

Pages carry frontmatter, and `php artisan wiki:lint` fails the build when a page
rots. The rules it enforces are written down in [`_meta/lint.md`](_meta/lint.md).
See [[operations/documentation]] for the loop that keeps pages current.

## Architecture — why the shape is the shape

- [[architecture/actions-and-controllers]]
- [[architecture/fail-closed-scoping]]
- [[architecture/resolve-before-routing]]
- [[architecture/six-method-spine]]
- [[architecture/two-gate-authorization]]
- [[architecture/fast-blocking-gates]]
- [[architecture/graph-before-grep]]
- [[architecture/type-safety]]
- [[architecture/convention-guards]]
- [[architecture/instruction-integrity]]
- [[architecture/better-defaults]]

## Domains — how each part works

- [[domains/multi-tenancy]]
- [[domains/organization-resolvers]]
- [[domains/reserved-slugs]]
- [[domains/organization-membership-lifecycle]]
- [[domains/organization-network-policy]]
- [[domains/two-factor-by-role]]
- [[domains/disposable-email-blocking]]
- [[domains/phone-verification]]
- [[domains/organization-archive]]
- [[domains/organization-logo]]
- [[domains/media-library]]
- [[domains/password-breach-check]]
- [[domains/auth-drivers]] (superseded by [[features/authentication]])
- [[domains/authorization]]
- [[domains/resources]]
- [[domains/feature-flags]]
- [[domains/models]]
- [[domains/data-objects]]
- [[domains/http-layer]]
- [[domains/events-and-notifications]]
- [[domains/console-commands]]

## The UX layer

- [[domains/ux-search-and-palette]]
- [[domains/ux-list-kit]]
- [[domains/ux-filters-and-saved-searches]]
- [[domains/ux-primitives]]
- [[domains/ux-motion-and-a11y]]
- [[domains/ux-branding]]
- [[domains/ux-realtime-notifications]]
- [[domains/ux-forms-precognition]]
- [[domains/ux-onboarding]]
- [[domains/ux-import-and-uploads]]
- [[domains/ux-i18n]]
- [[domains/ux-help-drawer]]
- [[domains/ux-convention-tests]]

## The AI layer

- [[domains/ai-layer-overview]]
- [[domains/ai-agents-and-tools]]
- [[domains/ai-injection-defense]]
- [[domains/ai-confirm-tokens]]
- [[domains/ai-blocks]]
- [[domains/ai-metering-and-quotas]]
- [[domains/ai-retrieval]]
- [[domains/ai-memory]]
- [[domains/ai-kill-switch-and-reservations]]
- [[domains/ai-proposals-inbox]]
- [[domains/ai-mcp-server]]
- [[domains/ai-evals]]

## Features — what a user touches

- [[features/authentication]]
- [[features/account-settings]]
- [[features/organizations]]
- [[features/pages]]
- [[features/interface]]

## Operations — running, testing, shipping

- [[operations/setup]]
- [[operations/contributing]]
- [[operations/ci]]
- [[operations/testing]]
- [[operations/tooling]]
- [[operations/packages]]
- [[operations/commands]]
- [[operations/releases]]
- [[operations/code-knowledge-graphs]]
- [[operations/runtime]]
- [[operations/hosting]]
- [[operations/documentation]]
- [[operations/ops-api-tokens]]
- [[operations/ops-api-token-hardening]]
- [[operations/supply-chain]]
- [[operations/ops-read-api]]
- [[operations/ops-usage-and-limits]]
- [[operations/ops-audit-log]]
- [[operations/ops-gdpr]]
- [[operations/ops-health]]
- [[operations/ops-error-reporting]]
- [[operations/ops-analytics]]
- [[operations/ops-webhooks]]
- [[operations/ops-billing]]
- [[operations/ops-csp]]
- [[operations/ops-admin-area]]
- [[operations/ops-support-access]]
- [[operations/ops-signup-modes]]
- [[operations/ops-org-export]]
- [[operations/ops-row-level-security]]
- [[operations/demo-seeder]]
- [[operations/doc-reference-lint]]

## Decisions — what was built, and what was left out

- [[decisions/org-access]]
- [[decisions/resource-spine]]
- [[decisions/ci-quality]]
- [[decisions/agent-dx]]
- [[decisions/not-included]]
