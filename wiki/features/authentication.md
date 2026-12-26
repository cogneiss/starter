---
title: Authentication
status: current
supersedes:
    - domains/auth-drivers
code_refs:
    - app/Http/Controllers/SessionController.php
    - app/Http/Controllers/UserMagicLinkController.php
    - app/Http/Controllers/UserPasskeyController.php
    - app/Http/Controllers/UserTwoFactorAuthenticationController.php
    - app/Http/Controllers/SocialAuthController.php
    - app/Http/Controllers/UserEmailVerificationController.php
    - app/Http/Controllers/UserPasswordController.php
    - app/Providers/FortifyServiceProvider.php
    - config/fortify.php
    - app/Actions/CreateSessionFromMagicLink.php
    - app/Actions/LinkSocialAccount.php
    - app/Actions/EnabledSocialProviders.php
    - app/Support/Socialite/MicrosoftProvider.php
    - app/Http/Requests/CreateSessionRequest.php
    - app/Actions/CreateUser.php
    - app/Actions/CreateUserEmailResetNotification.php
    - app/Actions/CreateUserEmailVerificationNotification.php
    - app/Actions/CreateUserMagicLinkNotification.php
    - app/Actions/CreateUserPassword.php
    - app/Http/Controllers/UserEmailResetNotificationController.php
    - app/Http/Controllers/UserEmailVerificationNotificationController.php
    - app/Http/Requests/CreateUserEmailResetNotificationRequest.php
    - app/Http/Requests/CreateUserMagicLinkRequest.php
    - app/Http/Requests/CreateUserPasswordRequest.php
    - app/Http/Requests/ShowUserTwoFactorAuthenticationRequest.php
    - app/Actions/RecordLegalAcceptance.php
    - app/Models/LegalAcceptance.php
    - app/Http/Requests/CreateUserRequest.php
    - config/services.php
    - vendor/laravel/socialite/src/SocialiteManager.php
    - tests/Feature/Controllers/SocialAuthControllerTest.php
updated: 2026-12-26
---

# Authentication

Fortify does the protocol work for two-factor authentication and passkeys only.
`config/fortify.php` lists just the values that differ from Fortify's own
defaults: lowercased usernames, `/dashboard` as the home path, the named
limiters, and a features list holding two-factor (with `confirm` and
`confirmPassword`) and passkeys (with `confirmPassword`). Guard, password broker,
`email` as the username field, views and route prefix come from the package
defaults in `vendor/laravel/fortify/config/fortify.php`, as do the passkey
relying-party, origin, handle-secret and timeout settings. The `login`,
`two-factor` and `passkeys` limiters are defined in
`app/Providers/FortifyServiceProvider.php`. Registration, password reset, email
verification, profile and password updates are the kit's own routes and
controllers in `routes/web.php`, not Fortify features. The controllers here are
the kit's own screens on top of it.

| Path                  | Where it lives                                                                      |
| --------------------- | ----------------------------------------------------------------------------------- |
| Registration          | name, email, password; sends a verification email and signs the user in             |
| Password login        | `SessionController`, with "remember me" and rate limiting                           |
| Social login          | `SocialAuthController` + `app/Actions/LinkSocialAccount.php`                        |
| Magic link            | `UserMagicLinkController` + `app/Actions/CreateSessionFromMagicLink.php`            |
| Passkeys              | `UserPasskeyController` — WebAuthn through Fortify, passwordless, 10 tries a minute |
| Two-factor            | `UserTwoFactorAuthenticationController` — TOTP, QR code, single-use recovery codes  |
| Password reset        | `UserEmailResetNotificationController` and `UserPasswordController`, not Fortify    |
| Email verification    | `UserEmailVerificationController`, plus a `verified` guard on the dashboard         |
| Password confirmation | re-prompts before sensitive settings changes                                        |

## The rules that cut across all of them

- **Every path respects two-factor.** A magic link, a passkey or a social
  callback hands a 2FA user to the challenge screen; none is a way around it. This is the kind of gap
  that appears when each sign-in path is built separately, so it is worth
  re-checking when adding one.
- **Magic link tokens last 15 minutes, work once, and never reveal whether an
  address is registered.** The last part is why the response is identical for a
  known and an unknown email.
- **The magic-link request form carries the same bot friction as every other
  unauthenticated form** — a honeypot field and a minimum dwell time, invisible
  to a person filling it in ([[operations/ops-csp]]).
- **Social login links rather than duplicates.** An OAuth email matching an
  existing _verified_ account links to it; an unverified match is refused, because
  accepting it would let anyone who can receive OAuth for an address take over an
  account that never proved it owned that address. A new identity is also
  refused when its email is empty or the provider does not vouch for it: GitHub
  returns only a verified primary address, Google must say `email_verified`,
  Microsoft must say `xms_edov` in its ID token, and any other provider is
  refused (`app/Actions/LinkSocialAccount.php`).
- **A Microsoft identity is the ID token's `tid:oid`, never an email.**
  `app/Support/Socialite/MicrosoftProvider.php` validates the ID token
  (signature, issuer, audience, expiry), keys the account on tenant and object
  id, and reads the address from the token's `email` claim, not from the user
  principal name or Graph `mail`, which a tenant administrator chooses. The
  address counts only when `xms_edov` is `true`, `1`, `"1"` or `"true"`. A
  configured `MICROSOFT_TENANT` id must equal the token's `tid`, and any value
  that is not an id, `organizations` or `common` refuses every sign-in. A
  personal account (the consumer tenant) is never linked to an existing account
  by email in `app/Actions/LinkSocialAccount.php`, since `xms_edov` does not
  mean a domain owner vouches there. A refusal by the driver, a state this
  browser did not start, or an `error=` from the provider ends at the login page
  with a message instead of an error page (`SocialAuthController`). The
  redirect URI is built from `APP_URL` in `config/services.php`, because the
  manager resolves a relative one against the request host. Not run against a
  real Entra tenant.
- **Microsoft sign-in still needs Microsoft Graph.** The identity comes from the
  ID token, but the parent driver fetches the Graph profile first, so a Graph
  outage blocks sign-in (`app/Support/Socialite/MicrosoftProvider.php`).
- **Start a social sign-in on the `APP_URL` host.** All three callbacks resolve
  to that host (`config/services.php`,
  `vendor/laravel/socialite/src/SocialiteManager.php`), and with `SESSION_DOMAIN` unset the
  session cookie stays on the host that set it. A sign-in started on an
  organization subdomain cannot complete
  (`tests/Feature/Controllers/SocialAuthControllerTest.php` asserts the cookie;
  the cross-host callback is reasoned, not run in a browser).
- **An address is lower-cased before it is compared.** The models store an
  address in lower case ([[domains/models]]), and PostgreSQL and SQLite compare
  text by case. So `SessionController`, `UserEmailResetNotificationController`,
  `UserPasswordController`, `app/Actions/CreateUserMagicLinkNotification.php`
  and `app/Actions/LinkSocialAccount.php` each lower-case the address once,
  before the first query that uses it. `lowercase_usernames` in
  `config/fortify.php` does not do this for them: it acts on Fortify's own
  login pipeline, which these controllers do not use.
- **Passkey sign-in is throttled like password login.** The `passkeys` limiter in
  `FortifyServiceProvider` allows 10 attempts a minute per credential id and IP,
  falling back to the session when no credential id is sent.
- **An organization can require two-factor for everyone in it.** Members without
  it are held on the setup screen by the `two-factor` middleware
  ([[domains/http-layer]]).

Social login is off behind a feature flag and needs credentials before a provider
button appears at all. `app/Actions/EnabledSocialProviders.php` is the one place
that decides which of `google`, `github` and `microsoft` are live: the
`social-login-enabled` flag must be on and `services.<provider>.client_id` must be
non-empty. `SessionController` passes that list to the login page and
`SocialAuthController` returns a 404 for any provider outside it
([[domains/feature-flags]]).

## Sign-up, reset, magic link and verification mechanics

Each of these is a thin controller over an action in `app/Actions`.

- **Sign-up.** `app/Actions/CreateUser.php` runs in one transaction: it creates
  the user, creates a personal organization named after the user through
  `CreateOrganization`, and fires `Registered`. `UserController::store` then logs
  the user in and regenerates the session.
- **Password reset request.** `UserEmailResetNotificationController::store`
  passes only the email to `app/Actions/CreateUserEmailResetNotification.php`,
  which calls `Password::sendResetLink`. The reply is the same sentence whether
  or not the account exists. `CreateUserEmailResetNotificationRequest` checks
  only `required` and `email`; it does not use `ValidEmail`.
- **Password reset.** `app/Actions/CreateUserPassword.php` wraps
  `Password::reset` in a transaction, sets the new password, rotates
  `remember_token` and fires `PasswordReset`. `CreateUserPasswordRequest`
  requires `token`, `email` and a confirmed password meeting `Password::defaults()`.
  `UserPasswordController::store` turns any status other than a successful reset
  into a validation error on `email`.
- **Magic link.** `app/Actions/CreateUserMagicLinkNotification.php` returns
  silently for an unknown email. Otherwise it stores a 40-character random token
  in the cache under `magic-link:<token>` with the user id, for
  `auth.magic_link.expire` minutes, and notifies the user. Tokens live in the
  cache, so production needs a shared, persistent `CACHE_STORE`.
  `CreateUserMagicLinkRequest` checks `required`, `string`, `max:255` and
  `email`. Like the password login it does not use `ValidEmail`, which accepts
  lower case only: the form looks an address up and stores nothing, so an
  address typed with capitals is accepted and the action lower-cases it. In
  `routes/web.php` both the request and the link itself are `throttle:6,1`, and
  the request also carries `friction`.
- **Verification email.** `UserEmailVerificationNotificationController` redirects
  an already verified user to the dashboard on both `create` and `store`;
  otherwise `store` calls `app/Actions/CreateUserEmailVerificationNotification.php`
  and flashes `verification-link-sent`. The route is `throttle:6,1`.
- **Two-factor screen.** `ShowUserTwoFactorAuthenticationRequest` has no rules.
  It exists to mix in Fortify's `InteractsWithTwoFactorState` for
  `UserTwoFactorAuthenticationController::show`.

`UserEmailVerificationController::update` type-hints Laravel's own
`EmailVerificationRequest`, so there is no app-level request class for it.

## One login flow, no driver setting

Login is always email and password plus whichever social providers are enabled.
`SessionController` checks the credentials itself and dispatches
`Illuminate\Auth\Events\Failed` on a miss, which `RecordFailedLogin` turns into
a login-history row without the password. There is no `AUTH_DRIVER` setting any
more: it only ever accepted `password`, and the pluggable driver seam it fronted
was removed. The superseded page `wiki/domains/auth-drivers.md` keeps the reasoning.

Anyone adding SAML or OIDC later must follow the rules that lived on the old
interface; the first two are now a docblock on `SocialAuthController`:

- Check the assertion against the request host before trusting it. An assertion
  minted for one host and replayed at another signs the attacker into a different
  organization.
- Deny by default. Do not provision an account for an unknown identity unless the
  organization has explicitly opted in.
- Fail closed when the configured flow is unknown or cannot decide.

Signing out ends an active impersonation first: `SessionController::destroy`
calls `StopImpersonation` before logging the guard out.

Sign-in attempts are recorded by listeners
([[domains/events-and-notifications]]).

## Who may register

Every new account also records acceptance of the terms and privacy documents. `CreateUser` calls
`RecordLegalAcceptance` inside its transaction, so a failure leaves no account, and the version
comes from the file, never the request. The register form requires the `terms` box; a first
social sign-in has no form, so the login page tells the person that continuing accepts both
(`app/Actions/RecordLegalAcceptance.php`). Accounts that registered before this existed have no
row and are not asked again.

Registration is gated by the platform's signup mode, enforced in `CreateUser`, so
the register form and a first social sign-in follow one rule: open, invite only or
waitlist, with a signed link in waitlist mode and the invitation token in invite-only mode (`app/Actions/CreateUser.php`,
`app/Actions/LinkSocialAccount.php`). A provider-verified address counts as proof
of ownership. See [[operations/ops-signup-modes]]. Passwords are also checked against known breaches
([[domains/password-breach-check]]).
