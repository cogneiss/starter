---
title: Phone number and texted-code verification
status: current
supersedes: []
code_refs:
    - config/phone.php
    - app/Actions/NormalizePhone.php
    - app/Rules/ValidPhone.php
    - app/Actions/SendPhoneCode.php
    - app/Actions/VerifyPhone.php
    - app/Support/PhoneVerification.php
    - app/Contracts/SmsSender.php
    - app/Support/Sms/LogSmsSender.php
    - app/Http/Controllers/PhoneCodeController.php
    - app/Http/Controllers/PhoneVerificationController.php
    - app/Http/Requests/VerifyPhoneRequest.php
    - app/Data/PhoneVerificationData.php
    - app/Providers/AppServiceProvider.php
updated: 2026-12-26
---

# Phone number and texted-code verification

A member can store a phone number on their profile and, when the platform turns
it on, confirm it with a code sent by text.

## Storing a number

`App\Actions\NormalizePhone` is the one answer for validity and storage: it
returns the number as E.164 or null (`propaganistas/laravel-phone`).
`App\Rules\ValidPhone` calls it, so what validates is what is stored.
`PHONE_DEFAULT_COUNTRY` (`config/phone.php`) lets a national number of that
country pass; blank means the number must start with `+` and a country code.

## Confirming it

Off unless `PHONE_VERIFICATION_ENABLED` is true. `PhoneVerification::enabled()`
also needs the driver to report itself available.

- `phone-code.store` (`PhoneCodeController`) is a 404 when the feature is off,
  then calls `SendPhoneCode`. It refuses a number that is already verified, and a
  number that is not a mobile.
- `phone-verification.store` (`PhoneVerificationController`) calls `VerifyPhone`.

The six-digit code is stored hashed together with the number, so a code sent to
the old number cannot confirm a new one, and it lives `code_minutes` (10). Limits
in `config/phone.php`: 60 seconds between sends, 3 sends per number per hour, 20
per IP per day, a platform-wide daily cap (200 or `PHONE_VERIFICATION_DAILY_CAP`),
and 5 wrong tries before the code is dropped. Counters increment first and
compare the returned count, so parallel requests cannot both pass. The number
counter key is an HMAC of the number, because the default cache is a database
table. Wrong and expired codes give one message.

## Driver

`App\Contracts\SmsSender` has one implementation, `LogSmsSender`, which writes the
message to the log and reports itself unavailable in production. No real text is
sent. `AppServiceProvider` binds the class named by `phone.verification.driver` from
`phone.verification.drivers`, so a real provider is a new class added there.
`PhoneVerificationData` tells the profile page whether the number is verified and
whether a code is pending.
