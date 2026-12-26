---
title: The auth driver seam
status: superseded
supersedes: []
code_refs:
    - app/Http/Controllers/SessionController.php
    - app/Http/Controllers/SocialAuthController.php
    - app/Actions/EnabledSocialProviders.php
    - config/services.php
    - app/Actions/LinkSocialAccount.php
    - app/Support/Socialite/MicrosoftProvider.php
    - .ai/rules/database.md
updated: 2026-12-26
---

# The auth driver seam

Superseded by [[features/authentication]]. The `AuthDriver` interface, its
resolver and both drivers were removed: only the password driver was ever
registered, so the seam had no second user. `SessionController` and
`SocialAuthController` now do the work directly (`SessionController::destroy` also expires the `cookie_consent` cookie, see [[operations/ops-analytics]]), and
`app/Actions/EnabledSocialProviders.php` holds the provider list. The text under
this heading is kept for the record of what existed and why. The one current
section is "Brokered SSO driver" at the end.

`app/Auth/Contracts/AuthDriver.php` is a three-method interface — `key()`,
`redirect()`, `authenticate()` — and `app/Auth/AuthDriverResolver.php` hands out
the driver for a key, throwing on an unknown one rather than falling back to a
default.

Two drivers ship:

- `PasswordAuthDriver` — email and password. Its `redirect()` renders
  `session/create` with `canResetPassword` and `canRegister` (each true only
  when the `password.request` or `register` route exists), the flash `status`
  and the enabled social providers.
- `SocialAuthDriver` — Socialite, with `PROVIDERS = ['google', 'github',
'microsoft']`. `enabledProviders()` returns only providers that pass two
  checks: the `social-login-enabled` feature flag
  (`App\Enums\KnownFeatures::SocialLoginEnabled`), and a non-empty
  `services.<provider>.client_id` in `config/services.php`. Missing credentials
  mean the button is absent, not broken.

## Why a seam rather than a driver per protocol

The seam exists so SAML or OIDC can be added without touching the controllers.
SAML and OIDC themselves were left out on purpose: heavy dependencies, and
per-provider debugging that a starter kit cannot pre-empt
([[decisions/not-included]]).

Read the warning in the `AuthDriver` docblock before writing one. It records two
traps that are easy to hit and hard to notice: an SSO flow that replays a host
supplied by the request, and a driver that defaults to allowing sign-in when it
cannot decide. Both fail open, which is the wrong direction for an authentication
component.

Note the naming: `app/Auth/Contracts/` holds both `AuthDriver` and
`OrganizationResolver`, and `app/Auth/Resolvers/` holds the latter's
implementations ([[domains/organization-resolvers]]). Sign-in and tenancy share a
directory but not a mechanism.

The user-facing flows built on these are in [[features/authentication]].

## Brokered SSO driver

Current, unlike the history above ([[features/authentication]]). Not run here.

What ships: password, passkey and magic-link sign-in, and Google, GitHub or
Microsoft through Socialite (`app/Actions/EnabledSocialProviders.php`,
`app/Http/Controllers/SocialAuthController.php`,
`app/Support/Socialite/MicrosoftProvider.php`). No SAML or OIDC flow ships, and
no `AuthDriver` interface or resolver exists any more: you write the flow.

A broker such as WorkOS speaks SAML and OIDC to each customer's identity provider
and gives the application one redirect and callback protocol. The broker's package
and its API are not documented here.

Steps:

1. Add the broker's package and put its keys in `config/services.php`, read from
   the environment. Show the sign-in option only when the keys are set, as
   `EnabledSocialProviders` does.
2. Store which organization owns which broker connection. This is a schema change,
   so design it first (`.ai/rules/database.md`).
3. Add a redirect route and a callback route shaped like `SocialAuthController`.
   If there is now more than one kind of driver, that is the point to bring an
   `AuthDriver` interface back.
4. On callback, keep the two-factor hand-off and regenerate the session, as
   `SocialAuthController::update` does.

Two traps, both from the `SocialAuthController` docblock. Both fail open:

- Verify the assertion against the request host before trusting it. An assertion
  minted for one host and replayed at another signs the attacker into a different
  organization.
- Default to deny. Never provision an account for an unknown identity unless the
  organization has explicitly opted in. `app/Actions/LinkSocialAccount.php` refuses
  any provider other than google, github and microsoft. Do not just add the broker to that
  list: it would then create accounts with no organization opt-in.

What to test:

- An assertion for another organization's connection or host is refused.
- An unknown identity gets no account while the organization has not opted in.
- A member with two-factor on is still challenged.
- With no keys set, both routes answer 404.
