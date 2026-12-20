---
title: Platform settings, signup modes and the waitlist
status: current
supersedes: []
code_refs:
    - app/Support/PlatformSettings.php
    - app/Models/PlatformSetting.php
    - app/Enums/PlatformSettingKey.php
    - app/Enums/SignupMode.php
    - app/Actions/UpdatePlatformSettings.php
    - app/Http/Controllers/Admin/AdminPlatformSettingController.php
    - config/platform.php
    - app/Actions/AssertRegistrationAllowed.php
    - app/Actions/CreateUser.php
    - app/Actions/LinkSocialAccount.php
    - app/Actions/JoinWaitlist.php
    - app/Actions/DecideWaitlistEntry.php
    - app/Http/Controllers/UserController.php
    - app/Http/Controllers/WaitlistController.php
    - app/Http/Controllers/Admin/AdminWaitlistController.php
    - app/Notifications/WaitlistApproved.php
    - app/Models/WaitlistEntry.php
    - app/Providers/AppServiceProvider.php
    - routes/web.php
    - database/migrations/2026_12_21_000100_create_platform_settings_table.php
    - database/migrations/2026_12_22_000100_create_waitlist_entries_table.php
    - tests/Feature/PlatformSettingsTest.php
    - tests/Unit/Support/PlatformSettingsTest.php
    - tests/Feature/SignupModeTest.php
    - tests/Feature/WaitlistTest.php
    - todo/specs/adonis-adoption.md
updated: 2026-12-21
---

# Platform settings, signup modes and the waitlist

## Platform settings

Two values that belong to the whole platform, not to an organization, live in
the `platform_settings` table: `signup_mode` and `ai_kill_switch`
(`PlatformSettingKey`). Admins edit them on `admin/settings`
(`AdminPlatformSettingController`, behind the platform-admin gate that answers
404 to everyone else).

- `PlatformSettings` reads through the cache for `platform.cache_seconds` (60)
  under `platform-setting:<key>`, and forgets the key after the commit of a write.
- With no row, or with the database unreachable, a read returns the default from
  `config/platform.php` (`open`, kill switch off). A database outage never
  becomes an error here.
- `UpdatePlatformSettings` writes one audit entry per changed value, with the old
  and new value and the admin as causer. An unchanged value writes nothing.
- The setter rejects a value of the wrong type for its key.

Pennant was not used: its store here is `array`, so nothing would persist
(`todo/specs/adonis-adoption.md`, section 5.1). The kill switch is described in
[[domains/ai-kill-switch-and-reservations]].

## The three modes

`CreateUser` is the single chokepoint for creating an account, and it calls
`AssertRegistrationAllowed` first. The register form (`UserController@store`) and
a first social sign-in (`LinkSocialAccount`) both go through it, so one rule
covers both. A refusal is `RegistrationClosedException`, rendered as a 403 page
that says registration is closed (`AppServiceProvider`). It never says whether an
address is invited or listed. An existing user can always sign in.

| Mode | Admits |
| --- | --- |
| `open` | anyone |
| `invite_only` | an address with a pending, unexpired `organization_invitations` row, matched lower-case |
| `waitlist` | an address with an approved entry, plus proof of owning it (below) |

### Waitlist

- `waitlist.create` and `waitlist.store` are public; the store route has
  `throttle:6,1` and the `friction` middleware. `JoinWaitlist` is a
  `firstOrCreate` on the lower-cased email, and the controller answers with the
  same thanks message whether the address was new, waiting or already decided.
- `DecideWaitlistEntry` approves or rejects (admin waitlist page), writes an
  audit entry, and on approval mails `WaitlistApproved`: a signed register link
  that expires after 7 days (`LINK_DAYS`). Repeating the same decision does
  nothing, so a double click sends one mail.
- `CreateUser` deletes the entry in the transaction that creates the user.

An approved entry alone is not enough. Anybody can type an approved address into
the register form, so `AssertRegistrationAllowed` also requires the signed link's
`expires` and `signature` values to validate for that email, or the sign-in to
come from a provider that vouches for the address (`emailVerified`). This came
from `9e7ff36`; the first version trusted the entry alone.

## Known gap: invite-only carries no invitation token

In `invite_only`, `AssertRegistrationAllowed::hasPendingInvitation` checks only
that a pending invitation exists for the typed email. The register request
carries no invitation token, so anyone who knows an invited address can register
it before the invitee does. The waitlist mode closes the same hole with the
signed link; invite-only does not. Nothing in `tests/Feature/SignupModeTest.php`
covers a token, because there is none. The fix would be to mail a signed link on
invitation, as the waitlist does. This is documented as a gap, not designed
behaviour.

Proof: `SignupModeTest.php` covers every mode on both paths and mixed-case
email; `WaitlistTest.php` covers join, duplicate, approve, tampered or expired
link and a non-admin.
