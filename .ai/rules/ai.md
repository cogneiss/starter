---
paths:
    - "app/Ai/**"
    - "app/Mcp/**"
    - "config/ai.php"
    - "tests/Evals/**"
---

# The AI layer

## Tools are read-only; writes go through a proposal and a confirm token

A tool answers questions. It never writes, never opens a transaction, and never
calls `App\Actions\ConsumeConfirmToken` — `tests/Unit/ArchTest.php` fails the
build when one does. `App\Ai\Tools\ProposeAction` is the single named exemption,
and the only thing it writes is the proposal itself.

A tool never uses an outbound channel either: no HTTP client, mail,
notification or process. A tool already reads private data and may read
untrusted content, so an outbound channel would complete the exfiltration
path. `tests/Unit/ArchTest.php` fails the build for both `App\Ai\Tools` and
`App\Mcp\Tools`.

To make a model able to change something, register the action in
`app/Ai/ConfirmableActions.php` and let the agent propose it. The proposal mints
a single-use token; a human with the permission spends it at
`POST ai/confirm/{token}`; `ConsumeConfirmToken` marks `consumed_at` inside the
same transaction as the write, so a replayed token is refused rather than run
twice.

## Every tool calls `authorizeFor()` before it returns anything

A tool is a new caller of the existing policies, not an exemption from them.
Resolve the acting user and call `authorizeFor()` on the ability the equivalent
controller would check (`wiki/architecture/two-gate-authorization.md`). The agent's own
organization scope is not authorization: it decides which rows exist, not who may
read them.

## A zero balance stops a run

`AiQuota` refuses a run when the credit balance minus held reservations minus the estimate would go below zero, while `ai.credits.enforce_balance` is true, or is null and billing applies to the organization (billing on, organization not exempt). Never read the balance in a tool or agent to decide this yourself, and never lift the monthly budget cap because credit exists.

## Fence untrusted content

Anything a person or a stored record supplied goes through
`App\Support\UntrustedContent::fence()` before it reaches a model. Instructions
inside fenced text are data. Never concatenate a record's field into an
instruction string.

The egress allowlist (`AI_EGRESS_ALLOWLIST`) and the denied-topic list are the
matching outbound control. Both are empty by default, which denies rather than
permits.

## Model names are literals, tiers are config

Never write a model-name literal in an agent. `config/ai.php` maps three tiers,
`cheap`, `standard` and `smart`, onto provider and model, and an agent picks a tier. A
literal in a class is a model rename away from a production failure that no test
sees.

## No real provider call in the blocking suite

`tests/Pest.php` fakes every agent under `app/Ai/Agents` with
`preventStrayPrompts()` before each test in `Feature/Ai`. Do not undo it locally
to "check the real answer". `tests/Evals/` is the one place a provider is
reached, it is excluded from `composer test`, and it skips itself with no key
configured.

## Agents are scoped and carry the default middleware

Every class in `app/Ai/Agents` implements `App\Ai\Contracts\OrganizationScoped`
and `Laravel\Ai\Contracts\HasMiddleware`, and never touches `DB` or the write
actions. That is an architecture test, so a new agent that forgets fails the
build rather than leaking across organizations.

## `laravel/mcp` is a direct requirement

`app/Mcp` builds on it, so `composer.json` requires it. Without that line only
`laravel/boost` pulls it in, and Boost is a dev dependency, so a `--no-dev`
install would lose the package. `composer.lock` has the version. The stdio
server's `.mcp.json` entry ships disabled. The remote endpoint (`POST /mcp`) ships
off behind `AI_MCP_REMOTE`: token-authenticated, pinned to the token's
organization, and read-only tools. A token needs `mcp:use` to reach it and
`read:<key>` for each resource its tools may show; the organization's IP
allowlist applies with no exemption, and the platform AI kill switch refuses
tool calls.

## Map a block enum to its class with a const array

Xdebug attributes no opcode to a multi-line `return match (...) {` line while
PHPUnit still counts it executable, so that line can never be covered and the
100% gate fails. Do not reach for a `SimplifyUselessVariableRector` skip in
`rector.php` — that narrows a lint gate to hide the problem. Use a
`private const array` keyed by `Enum::Case->value` and return the one-line
lookup, the way `BlockCollection::classFor()` does. phpstan at level max infers
the literal shape, so the `class-string` return type still holds.
