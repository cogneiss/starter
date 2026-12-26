---
title: The HTTP layer
status: current
supersedes: []
code_refs:
    - routes/web.php
    - app/Http/Controllers/UserController.php
    - app/Http/Requests/CreateUserRequest.php
    - app/Rules/ValidEmail.php
    - app/Rules/PublicHttpsUrl.php
    - app/Rules/IpRange.php
    - app/Rules/NotReservedSlug.php
    - app/Http/Middleware/HandleInertiaRequests.php
    - app/Http/Middleware/EnsureUserIsActive.php
    - app/Http/Middleware/EnsureTwoFactorEnabled.php
    - app/Http/Middleware/ForbiddenDuringImpersonation.php
    - app/Http/Middleware/HandleAppearance.php
    - app/Http/Middleware/HonorDoNotTrack.php
    - app/Http/Controllers/OrganizationController.php
    - app/Http/Requests/CreateUserEmailResetNotificationRequest.php
    - app/Http/Requests/CreateUserMagicLinkRequest.php
    - app/Http/Requests/CreateUserPasswordRequest.php
    - app/Http/Requests/DeleteBrowserSessionRequest.php
    - app/Http/Requests/DeleteUserRequest.php
    - app/Http/Requests/ShowUserTwoFactorAuthenticationRequest.php
    - app/Http/Requests/UpdateUserLocaleRequest.php
    - app/Http/Requests/UpdateUserNotificationPreferenceRequest.php
    - app/Http/Requests/UpdateUserPasswordRequest.php
    - app/Http/Requests/UpdateUserRequest.php
updated: 2026-12-26
---

# The HTTP layer

Seventy-nine controllers (six of them under `app/Http/Controllers/Admin`, the API
controllers not counted), forty-one form requests, twenty-six middleware, four
validation rules (`ValidEmail`, `PublicHttpsUrl`, `IpRange` and `NotReservedSlug`).

## Routes

`routes/web.php`. `/` renders the `welcome` page as the `home` route. Beside it
sit the public routes `blog.index`, `blog.show`, `changelog`, `sitemap` and
`robots` ([[features/pages]]); `HandleInertiaRequests` shares `appUrl` so a page
can build its canonical URL. The
dashboard sits behind `auth`, `verified`, `organization`, `two-factor`,
`onboarded` and `HandlePrecognitiveRequests` — the standard stack for anything
inside an organization.

Two small routes sit outside every group. `csrf-token` returns an empty response
so the browser can get a fresh session cookie after a token expires.
`.well-known/passkey-endpoints` returns JSON naming `passkey.show` as both the
enroll and manage URL, which is where a password manager looks.

In the signed-in group without an organization, the account routes
`user.destroy`, `password.edit`, `password.update`, `two-factor.show` and
`passkey.show` now also require `verified`, alongside `not-impersonating`.

Organization `create` and `store` are deliberately _outside_ the `organization`
middleware: a user with no organization has to be able to make one, and requiring
an organization to create an organization is a lockout. Settings, members and
invitations are all inside it.

`settings/organization/ai-usage` is inside it too, and that placement is the
whole of its tenancy: `OrganizationController::aiUsage()` reads the bound
organization from `OrganizationContext`, authorizes `view` on it, and summarizes
only that organization's spend. There is no organization id in the URL, so there
is nothing to tamper with ([[domains/ai-metering-and-quotas]]).

The AI routes sit in the `auth` and `two-factor` group and share one
`throttle:30,1` group in `routes/web.php`, so a loop in the browser cannot spend the quota in seconds.
Each is a POST that does one thing: `ai/blocks` runs the block composer,
`ai/proposals` asks a vertical for a proposal, `ai/draft` drafts field text,
`ai/assistant` sends a message to the assistant, and `ai/confirm/{token}` spends
a confirm token. All but the last carry the `organization` middleware (added on the route group,
since this group does not have it), because an
agent with no organization bound is an agent with nothing to scope its reads to
([[architecture/fail-closed-scoping]]).

`ai/confirm/{token}` deliberately does not. The token already names the
organization it was minted in, and the write is authorized from the token's own
record rather than from whatever organization the browser happens to have
switched to since ([[domains/ai-confirm-tokens]]). It is still inside the
throttle group.

The assistant's pages are GET routes in the standard stack for anything inside an
organization:
`assistant.index`, `assistant.create` and `assistant.show`, the last restricted
to a UUID. `AssistantController` answers 404 for the whole area when the
`AiAssistEnabled` feature is off for the organization, and it scopes
conversations in the query, so another member's or organization's conversation
id is a 404 too ([[domains/ai-assistant]], [[domains/feature-flags]]).

A separate `admin/*` group sits behind `auth`, `two-factor` and
`EnsurePlatformAdmin`, deliberately outside the `organization` middleware: the
control plane reads across every organization, and the gate denies with a 404,
so to anyone without the platform ability the routes simply do not exist
([[operations/ops-admin-area]]). Starting an impersonation
(`users/{user}/impersonation`, `user-impersonation.store`) is in that group, so
it needs the platform ability; stopping it (`DELETE impersonation`) stays in the
signed-in group.

Register, the magic-link request and invitation acceptance also picked up a
`friction` middleware alongside their existing throttle, and `UserController`
now renders its `create` page with a `FormFriction` prop and a `passwordRules`
string built from `Password::defaults()` — added friction for
unauthenticated form posts, on top of rate limiting rather than instead of it
([[operations/ops-csp]]).

The announcement routes are web routes too. `announcement.dismiss` is a POST
in the signed-in group, and the admin write screens
(`admin.announcements.create`, `store`, `edit`, `update`, `destroy`) sit in the
`admin/*` group, with `HandlePrecognitiveRequests` on `store` and `update`
([[operations/ops-admin-area]]).

The UX layer's routes sit inside that same signed-in group, with two additions to
it: the `onboarded` alias and `HandlePrecognitiveRequests`, so every form in the
group can be validated live without opting in per route
([[domains/ux-forms-precognition]]). `search` is the palette's endpoint
([[domains/ux-search-and-palette]]); `settings/saved-searches` is a full
resource ([[domains/ux-filters-and-saved-searches]]);
`settings/imports/*` covers templates, uploads, batches and retries
([[domains/ux-import-and-uploads]]); and `settings/locale` plus
`settings/notifications` persist the two preferences that were previously only
in the browser.

## Shared props

`HandleInertiaRequests` is the one place a prop reaches every page, so what it
adds is a standing cost. The UX layer added five: `locale`, `supportedLocales`
and `translations` ([[domains/ux-i18n]]), and `unreadNotifications` plus
`recentNotifications` ([[domains/ux-realtime-notifications]]).

Two details in there are load-bearing. `translations()` reads the `ui` file
through `Lang::getLoader()->load()` rather than `Lang::get()`, because `get()`
falls back to English for a missing key and quiet English on a French screen is
worse than a visible missing string. And the unread count is a query narrowed to
the bound organization, not a filter over the user's notifications — a count
cannot be filtered after the fact ([[domains/multi-tenancy]]). Only the five most
recent rows are shared; the rest are a request away.

`impersonating` is shared whenever the session is impersonating, even if the
impersonator can no longer be loaded: the prop then carries the id with a null
name, so the Stop button still renders. The middleware also turns server
rendering off for signed-in users and whenever `inertia.ssr.enabled` is false,
so SSR is opt-in and guest-only.

A sixth prop, `announcements`, carries the active banners for the bound
organization that the user has not dismissed: an empty array without a user and
an organization, otherwise one query through `VisibleAnnouncements` with the
audience and the dismissal in its where clause (`announcementsFor()` in
`HandleInertiaRequests`). A seventh, `aiAssist`, is a boolean: true when there is a user and an
organization and `ai-assist-enabled` is on for it, and it decides whether the
draft-with-AI button renders ([[domains/ai-agents-and-tools]]); it is also false while
the platform AI kill switch is on ([[domains/ai-kill-switch-and-reservations]]).
`helpTopic` is the docs page for the current route name, or null
([[domains/ux-help-drawer]]).

## Form requests

Every write goes through a form request in `app/Http/Requests`, named after the
action it validates (`CreateUserRequest`, `UpdateOrganizationRequest`, and so on).
Registration (`CreateUserRequest`) also requires `terms` to be accepted, and
`UserController@store` drops it before the attributes reach `CreateUser`. It checks the email field with
`app/Rules/ValidEmail.php`, and the profile form (`UpdateUserRequest`) does the
same for an address that changed. The rule matches the whole value against a
lower-case pattern and fails a value that is not a string. The pattern allows
an apostrophe before the `@` and a punycode top-level domain such as
`xn--p1ai`.

The account and sign-in requests are explained where they are used:
`CreateUserEmailResetNotificationRequest`, `CreateUserMagicLinkRequest`,
`CreateUserPasswordRequest` and `ShowUserTwoFactorAuthenticationRequest` in
[[features/authentication]];
`UpdateUserRequest`, `UpdateUserPasswordRequest`, `DeleteUserRequest`,
`DeleteBrowserSessionRequest`, `UpdateUserLocaleRequest` and
`UpdateUserNotificationPreferenceRequest` in [[features/account-settings]].
The `ValidEmail` rule is not universal: `CreateUserEmailResetNotificationRequest`
and `CreateUserMagicLinkRequest` use the plain `email` rule.

Authorization does not live here; it lives in the policies
([[architecture/two-gate-authorization]]).

## Middleware

| Middleware                     | Does                                                                      |
| ------------------------------ | ------------------------------------------------------------------------- |
| `HandleInertiaRequests`        | shares the props every page gets                                          |
| `ResolveOrganization`          | binds the current organization ([[domains/organization-resolvers]])       |
| `RequireOrganization`          | alias `organization` — no organization, no further                        |
| `EnsureUserIsActive`           | a suspended or deactivated user is signed out; an impersonated one ends the impersonation; an impersonation whose admin is deactivated or gone ends in a sign-out |
| `EnsureTwoFactorEnabled`       | alias `two-factor` — holds a member on setup when their org requires it, except while impersonating |
| `ForbiddenDuringImpersonation` | alias `not-impersonating` — blocks destructive routes while impersonating |
| `HandleAppearance`             | reads the `appearance` cookie so the server renders the right theme       |
| `HonorDoNotTrack`              | respects the `DNT` header                                                 |
| `SetLocale`                    | picks the request's language ([[domains/ux-i18n]])                        |
| `HandleBrand`                  | shares the organization's palette ([[domains/ux-branding]])               |
| `RedirectIfNotOnboarded`       | alias `onboarded` — holds a new member on the checklist                   |

The directory also holds `ApplyRateTier`, `EnsurePlatformAdmin`,
`EnsureTokenMatchesOrganization`, `LogApiRequest`, `ProtectPublicForm` and
`SetContentSecurityPolicy`, covered in the operations pages.

The order they run in, and why `ResolveOrganization` is special, is in
[[architecture/resolve-before-routing]]. Controllers stay cruddy —
[[architecture/actions-and-controllers]].

`UserController::create` passes the signup mode and, for a valid signed waitlist
link, the pre-filled email and its signature to the register page, and `store`
hands the link's `expires` and `signature` to `CreateUser`
([[operations/ops-signup-modes]]). The new web routes (waitlist, archive,
security, support access, exports, help) and their middleware are listed in
`routes/web.php`; each is described on its feature's page.
