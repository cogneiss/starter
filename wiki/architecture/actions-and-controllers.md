---
title: Actions and cruddy controllers
status: current
supersedes: []
code_refs:
    - app/Actions/CreateOrganization.php
    - app/Actions/SyncPermissions.php
    - app/Http/Controllers/OrganizationController.php
    - app/Http/Controllers/OrganizationSwitchController.php
    - app/Services/.gitkeep
    - app/Actions/SummarizeAiUsage.php
    - tests/Unit/ArchTest.php
updated: 2026-12-21
---

# Actions and cruddy controllers

Business logic lives in `app/Actions`, one class with one `handle()` method.
Controllers translate HTTP into a call on an action and a response; they hold no
rules of their own.

## Why actions rather than services

An action has exactly one entry point, so its callers are interchangeable: an
HTTP controller, a queued job, an Artisan command, a test. `app/Actions/CreateOrganization.php`
is called from `app/Http/Controllers/OrganizationController.php` and from the
seeding path; neither knows about the other. A service class with eight public
methods cannot make that promise — every caller depends on the whole surface.

`app/Services/` exists as a directory and holds nothing but `.gitkeep`. That is
deliberate: the shape of the kit puts logic in actions, and the empty directory
is where a genuine long-lived collaborator (an API client, a wrapper around a
third-party SDK) would go. Nothing in the kit needed one yet.

## Cruddy by design

Controllers stay on the resource verbs — `create`, `store`, `edit`, `update`,
`show`, `destroy` — one resource each. When a verb does not fit, the answer is a
new controller for a new resource, not a seventh method:
`app/Http/Controllers/OrganizationSwitchController.php` exists because "switch
the current organization" is its own resource, an update on the switch, not a
method on the organization controller.

`tests/Unit/ArchTest.php` carries the architecture presets that keep this honest,
including the rule that controllers are used from routes and nowhere else. It
ignores `Activity` and the `App\Http\Requests` namespace from the strict preset:
the audit model's insert override is protected because Eloquent's is. A
controller called from another controller is the first sign that the logic
belonged in an action.

`App\Http\Controllers\Concerns` is ignored by that rule, and it is the only
thing ignored. A trait exists to be used, and the traits there —
`ListsResources` among them ([[domains/ux-list-kit]]) — are used by controllers
only, so the rule would otherwise fail on the shared half of a controller rather
than on a controller calling another controller.

## Agents are callers, not a second home for logic

An AI agent is one more caller of an action, and the same rules bind it. The
`aiUsage()` method on `app/Http/Controllers/OrganizationController.php` renders
whatever `app/Actions/SummarizeAiUsage.php` returns; the aggregation, the pricing
and the thirty-day window live in the action, so `php artisan ai:usage` and the
page cannot disagree about the bill.

The direction only runs one way. `tests/Unit/ArchTest.php` asserts that nothing
in `App\Ai\Agents` touches `DB`, `ConsumeConfirmToken` or
`CreateOrganizationInvitation`: an agent may read and may propose, and a write it
performed itself would be a write nobody confirmed
([[domains/ai-confirm-tokens]]). The same file requires every vertical to
implement `OrganizationScoped` and `HasMiddleware`, which is how a new agent
inherits the tenancy and metering pipeline instead of quietly opting out of it.

Tools get a stricter version of the same rule, for `App\Ai\Tools` and
`App\Mcp\Tools` alike. They may not use `DB`, `ConsumeConfirmToken` or anything
in `App\Actions`, `App\Ai\Actions` or `App\Ai\Memory`. The file's comment
says banning the facade and the consumer was not enough, because `RememberFact`
once wrote memory through a class of its own. `ProposeAction` and its MCP twin
`ProposeChange` are the named exemptions, since the only thing they write is the
proposal. A class-level rule cannot see an Eloquent call, so a second test in the
same file scans the source of every tool for write verbs such as `save`,
`update`, `create`, `delete` and `sync`. It skips `ProposeAction`,
`ProposeChange` and `AuthorizesToolCall`, which writes only the audit record of a
refusal.

Tools also may not use an outbound channel: a second rule in `tests/Unit/ArchTest.php`
bars `Http`, `Mail`, `Notification`, `Process` and the Guzzle and Symfony Process
classes from both namespaces. A tool already reads private data and sees untrusted
content, so it must not also be able to send data out.

## Writing one

```bash
php artisan make:action CreateThing
```

Constructor-inject collaborators as private promoted properties, keep the class
`final readonly` where it holds no state, and wrap multi-model writes in
`DB::transaction()`. `app/Actions/SyncPermissions.php` is the example to copy for
an action that reconciles a whole table rather than creating one record.

See also [[architecture/six-method-spine]] for where an action sits relative to a
resource adapter, and [[domains/http-layer]] for the request/response half.
