---
title: Disposable email blocking
status: current
supersedes: []
code_refs:
    - app/Support/DisposableEmail.php
    - app/Rules/NotDisposableEmail.php
    - app/Exceptions/DisposableEmailException.php
    - config/email_blocking.php
    - app/Providers/AppServiceProvider.php
    - app/Actions/CreateUser.php
    - app/Actions/CreateOrganizationInvitation.php
    - app/Http/Requests/CreateUserRequest.php
    - app/Http/Requests/JoinWaitlistRequest.php
    - app/Imports/OrganizationInvitationImport.php
updated: 2026-12-26
---

# Disposable email blocking

Throwaway inboxes are refused where an address becomes an account, a waitlist
entry, an invitation or a changed address.

## The check

`App\Support\DisposableEmail::isBlocked()` is false when
`email_blocking.enabled` is off (`EMAIL_BLOCKING_ENABLED`, default on). Otherwise
it lowercases the address, converts the domain to its ASCII form so fullwidth
letters and ideographic dots cannot hide a listed domain, and walks the domain
and each parent. An address or domain a platform admin unblocked in the platform
settings (`PlatformSettings::allowedEmailSenders()`) passes first, by exact
address and then by domain or any parent. Only then is the domain looked up in
the list in `config/email_blocking.php`.

## Where it applies

`App\Rules\NotDisposableEmail` carries the check into form requests and answers
with `ui.email_blocking.refused`: `CreateUserRequest`, `UpdateUserRequest` (only
when the email changes) and `JoinWaitlistRequest`. `App\Actions\CreateUser` checks again and throws `DisposableEmailException`, which
`AppServiceProvider` registers as a 403 with the message "Use a permanent email
address". `App\Actions\CreateOrganizationInvitation` checks too and raises a
validation error on `email`. So an account or invitation path that skips the form
request is still closed.
`OrganizationInvitationImport` checks each row, so a bulk import refuses the same
addresses a single invitation would ([[domains/ux-import-and-uploads]]).

## What it does not do

The list is a short fixed config array, not a service. It does not look at MX
records.
