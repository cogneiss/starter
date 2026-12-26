---
title: Breached-password check
status: current
supersedes: []
code_refs:
    - app/Providers/AppServiceProvider.php
    - config/security.php
    - phpunit.xml
    - .env.example
    - tests/Feature/BreachedPasswordTest.php
updated: 2026-12-26
---

# Breached-password check

Passwords are refused when they appear in the Have I Been Pwned range API. The
rule is Laravel's own `Password::uncompromised()`, wired in
`AppServiceProvider::configurePasswordDefaults()`.

## Behaviour

- Default rule: minimum length 8, plus `uncompromised(threshold)` when
  `security.password_uncompromised` is true. The config is read when the rule is
  built, not at boot.
- The check is k-anonymity: only the first five characters of the SHA-1 hash
  leave the machine (docblock in `AppServiceProvider.php`).
- A breached password fails registration and password update with a 422;
  `tests/Feature/BreachedPasswordTest.php` fakes the HIBP host to show both.

## Config

All three keys live in `config/security.php`:

| Key | Env | Default |
| --- | --- | --- |
| `password_uncompromised` | `PASSWORD_UNCOMPROMISED` | on |
| `password_uncompromised_timeout` | `PASSWORD_UNCOMPROMISED_TIMEOUT` | 3 seconds |
| `password_uncompromised_threshold` | `PASSWORD_UNCOMPROMISED_THRESHOLD` | 0 |

The flag is parsed with `FILTER_VALIDATE_BOOL`: `0`, `false`, `off`, `no` and an
empty value turn it off, and so does any string PHP cannot read as a boolean, so a
typo disables the check (`.env.example` says the same). `phpunit.xml` forces it off for the test suite, and
`.env.example` documents it.

## The timeout, and what it costs

`Illuminate\Validation\NotPwnedVerifier` takes a timeout in its constructor and
defaults it to 30 seconds (`vendor/laravel/framework`, not a repo file).
`AppServiceProvider` extends the `UncompromisedVerifier` binding with one built
from `security.password_uncompromised_timeout`, so a slow HIBP holds a sign-up
request for three seconds, not thirty.

## Known limit

The check fails open. Laravel's rule passes when HIBP is unreachable, and a
timeout counts as unreachable. An outage therefore turns the check off instead of
blocking sign-up. The alternative, failing closed, would let a third party's
outage stop every registration. The framework verifier calls `report()` on the
exception it swallows; that is vendor behaviour, not something this repo tests.
