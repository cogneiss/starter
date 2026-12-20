---
title: AI layer overview
status: current
supersedes: []
code_refs:
    - config/ai.php
    - app/Support/AiAvailability.php
    - app/Support/AiTier.php
    - app/Ai/Agents/Concerns/HasDefaultMiddleware.php
    - app/Ai/Concerns/OrganizationScopedAgent.php
    - app/Console/Commands/AiInstallCommand.php
    - app/Ai/Contracts/OrganizationScoped.php
    - app/Providers/AiServiceProvider.php
updated: 2026-12-21
---

# AI layer overview

The starter ships a product AI layer built on `laravel/ai`: agents that answer
inside one organization, tools that never outrank the member who triggered them,
writes that are proposed rather than performed, and a record of every run.

It boots with no provider key. `App\Support\AiAvailability` reads
the `ai.providers` config. When no provider carries a key, or `AI_FAKE=true` is set,
every agent is answered by the SDK's fake gateway, so a fresh checkout demos and
its tests pass without an account anywhere.

## The pieces

| Directory             | What lives there                                                      |
| --------------------- | --------------------------------------------------------------------- |
| `app/Ai/Agents/`      | the agents: `Assistant`, `InvitationDrafter`, `DashboardBriefing`, `BlockComposer`, `FieldDrafter` |
| `app/Ai/Tools/`       | what an agent may do, each one authorized against a policy            |
| `app/Ai/Middleware/`  | quota, fencing, topic filtering and audit, in that order              |
| `app/Ai/Blocks/`      | the typed answer shapes the frontend can render                       |
| `app/Ai/Memory/`      | what the assistant remembers about one person in one organization     |
| `app/Support/Ai*.php` | availability, tiers, pricing, quota, retrieval and egress             |
| `app/Mcp/`            | the same registry surface, offered to an MCP client                   |

## The kernel every agent runs

Agents use `App\Ai\Agents\Concerns\HasDefaultMiddleware`, which returns one
pipeline in one order — `EnforceQuota`, `FenceUntrustedInput`, `FilterTopics`,
`RecordAudit`. On `laravel/ai` 1.x each of these wraps every model step
(`handle(PendingStep $step, Closure $next)`), not just the opening prompt; the
quota and topic checks act on the first step only. Quota is first so a prompt that will be refused is never paid
for; audit is last so the record describes what actually went out. The order is
the control, and it lives in one file so there is one place to change it and one
test to go red when it changes.

`App\Ai\Concerns\OrganizationScopedAgent` carries the organization and the user
an agent runs for. Nothing in the layer reads "the current organization" out of
the air: the middleware binds it through `OrganizationContext`, and the global
scope of [[domains/multi-tenancy]] does the filtering.

## Choosing a model

Agents ask for a tier, not a model name. `App\Support\AiTier::for()` resolves
`cheap`, `standard` or `smart` from `config/ai.php` into a provider and a model. Each tier
names a primary provider and a `failover` provider. When both carry a key,
`AiTier::for()` returns a `[provider => model]` map that the SDK walks left to
right and leaves the model itself null. Otherwise it returns the single primary
provider, which is the only shape a boot with blank keys sees. Each tier's
model and failover model default in `config/ai.php` and are overridable by an
env var; a blank value falls back to the default. By default `cheap` is Claude
Haiku, `standard` Sonnet and `smart` Opus. A model-name literal in an agent
class is the thing this exists to prevent — see [[domains/ai-metering-and-quotas]]
for how a tier's price is read back out of the same config.

`config/ai.php` lists only the values that differ from `laravel/ai`'s own
config, which the package merges underneath one level deep. The provider list,
their keys and the per-modality defaults (images, audio, embeddings) are not in
the file. They come from `vendor/laravel/ai/config/ai.php`, which is also where
`AiAvailability` finds the keys. The package default provider is `openai`, and the
app file overrides it to `anthropic` through `AI_DEFAULT_PROVIDER`.

The integer settings in `config/ai.php` (quotas, confirm TTL, briefing TTL,
memory fact cap) are cast with `(int) env(...)`, so a value set in `.env` as a
string still satisfies `config()->integer()`.

## Getting it running

`php artisan ai:install` prepares the database side (see
[[domains/ai-retrieval]] for the pgvector half). `php artisan app:doctor`
reports which providers carry keys, whether the fake gateway is answering,
whether retrieval is available, and whether every configured model has a price.

## Where the rest is written down

- [[domains/ai-agents-and-tools]] — what an agent may do and how it is checked
- [[domains/ai-injection-defense]] — the fence around untrusted content
- [[domains/ai-confirm-tokens]] — proposal, approval, single use
- [[domains/ai-blocks]] — the answer shapes the frontend renders
- [[domains/ai-metering-and-quotas]] — audit, cost, limits, reporting
- [[domains/ai-retrieval]] — embeddings and pgvector search
- [[domains/ai-memory]] — per-person, per-organization recall
- [[domains/ai-mcp-server]] — the registry over MCP
- [[domains/ai-kill-switch-and-reservations]] — the platform off switch and budget holds
- [[domains/ai-proposals-inbox]] — the list of pending proposals
- [[domains/ai-evals]] — grading prompts against real providers

## Scoped agents and the service provider

`app/Ai/Contracts/OrganizationScoped.php` is the interface for an agent that runs
for one member of one organization: it exposes `user` and `organization`. Per its
docblock the metering and guardrail middleware only act on these, and an
anonymous agent passes through untouched. `OrganizationScopedAgent` satisfies it.

`app/Providers/AiServiceProvider.php` keeps a key-less checkout usable. When
`AiAvailability::faked()` is true it fakes every agent with no canned responses,
so the gateway echoes the prompt back for any number of prompts. The agents are
the SDK's two anonymous agents plus every `*.php` directly in `app/Ai/Agents`.
It also registers friendly messages for `AiQuotaExceededException` (429) and
`BlockedEgressException` (502), kept here so the exception handler does not know
about the AI layer. `AiPlatformDisabledException` maps to a 503 the same way
(`app/Providers/AiServiceProvider.php`).
