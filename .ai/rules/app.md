---
paths:
  - 'app/**'
  - 'config/email_blocking.php'
  - 'config/phone.php'
---

# App

## Organization scoping is fail-closed — never filter by organization_id by hand
Organization-scoped models use `App\Concerns\BelongsToOrganization`, which adds the global scope and fills `organization_id`. Never write a manual `where('organization_id', ...)`; never bypass the scope except through `withoutOrganizationScope()`, and leave a comment saying why when you do.

Jobs that touch scoped models implement `App\Contracts\OrganizationAware` and return `WithOrganizationContext` from `middleware()`, otherwise the queue runs them with whatever organization the previous job left bound.

Tests that need a bound organization use `OrganizationContext::runAs()`. With nothing bound, a scoped query throws `OrganizationContextMissing` (`ORGANIZATIONS_STRICT=true`).

The user-facing word is always "organization", never "tenant".

## A member joins only through `AddOrganizationMember`
Never create an `OrganizationMembership` for a joining person by hand: `App\Actions\AddOrganizationMember` assigns the role and asks the seat guard. It adds existing accounts only; new accounts come from `CreateUser`. A change to who is active (join, removal, suspension, reactivation, account deletion, archive) dispatches `RecountOrganizationSeats` for the organization.

## An email address is lower-cased before it is compared
Stored addresses are lower case (`.ai/rules/database.md`). An address that comes from outside, such as a sign-in form, an OAuth identity, a console argument or an environment variable, goes through `Str::lower()` once, before the first query that compares it. PostgreSQL and SQLite compare by case, so `Ada@Example.com` finds no row there.

A form that stores an address keeps the `lowercase` rule beside `unique`. The `unique` rule compares what was typed, and without `lowercase` the model would then store something else.

## Two-factor policy, disposable email and phone numbers

`App\Support\TwoFactorPolicy` decides whether a member must use two-factor
authentication (an organization-wide switch or chosen roles) and how many grace
days they have; `EnsureTwoFactorEnabled` holds them once the grace ends. Never
re-implement that check in a controller.

A throwaway address is refused by `App\Support\DisposableEmail`, through the
`NotDisposableEmail` rule on every form that takes an address and in
`CreateUser` and `CreateOrganizationInvitation`. The list is in
`config/email_blocking.php`; a platform admin unblocks a domain or one address.

A phone number is stored through `NormalizePhone`. Verification by texted code
(`SendPhoneCode`, `VerifyPhone`) is off unless `config/phone.php` enables it, and
the only SMS driver writes the code to the log and reports itself unavailable in
production.
