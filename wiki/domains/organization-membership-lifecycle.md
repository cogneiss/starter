---
title: Ownership transfer, self-leave and the last-owner lock
status: current
supersedes: []
code_refs:
    - app/Actions/AssertNotLastActiveOwner.php
    - app/Actions/LeaveOrganization.php
    - app/Actions/TransferOrganizationOwnership.php
    - app/Actions/RemoveOrganizationMembership.php
    - app/Actions/SuspendOrganizationMembership.php
    - app/Actions/UpdateOrganizationMembershipRole.php
    - app/Actions/DeleteAccount.php
    - app/Actions/AddOrganizationMember.php
    - app/Actions/AcceptOrganizationInvitation.php
    - app/Actions/ReactivateOrganizationMembership.php
    - app/Actions/CreateOrganizationInvitation.php
    - app/Actions/DeleteUser.php
    - app/Actions/ArchiveOrganization.php
    - app/Contracts/SeatGuard.php
    - app/Contracts/SeatSync.php
    - app/Jobs/RecountOrganizationSeats.php
    - app/Billing/PlanSeatGuard.php
    - app/Billing/StripeSeatSync.php
    - app/Http/Controllers/OrganizationLeaveController.php
    - app/Http/Controllers/OrganizationOwnershipTransferController.php
    - app/Http/Requests/LeaveOrganizationRequest.php
    - app/Http/Requests/TransferOrganizationOwnershipRequest.php
    - config/organizations.php
    - routes/web.php
    - tests/Feature/OrganizationLeaveTest.php
    - tests/Feature/OrganizationOwnershipTransferTest.php
    - tests/Feature/GdprDeleteTest.php
    - todo/specs/adonis-adoption.md
updated: 2026-12-26
---

# Ownership transfer, self-leave and the last-owner lock

An organization must always keep one active owner. Every path that can remove
one goes through `AssertNotLastActiveOwner`, and the paths that take the lock
hold it for the whole change.

## The guard

`AssertNotLastActiveOwner::handle()` first runs `lockForUpdate` on the
organization row, then counts the other active members holding the protected owner role, not
counting a member whose account is disabled (the owner who stays must be able to
sign in). No other active owner means a `LastActiveOwnerException` (422). Callers: removal
(`RemoveOrganizationMembership`), suspension (`SuspendOrganizationMembership`),
role change (`UpdateOrganizationMembershipRole`) and account deletion
(`DeleteAccount` and the self-deletion in `DeleteUser`; `DeleteUser` also
refuses the last active platform admin under the same lock the admin disable
action takes).

The lock is the point. Without it two owners leaving at once each count two
owners and both succeed. The docblock says to call it inside the transaction of
the change it guards; the follow-up fix `62bf561` moved `DeleteAccount`'s check
inside its transaction for exactly this reason, and the second leaver now waits,
then counts one.

## Joining and seat seams

A person becomes a member in one place, `AddOrganizationMember::handle()`
(`app/Actions/AddOrganizationMember.php`). `AcceptOrganizationInvitation` calls
it, and `CreateUser` reaches it through that action when a registration carries
an invitation token, so the whole registration, account included, runs in one
transaction. It refuses an unsaved `User`: accounts are created by `CreateUser`,
which runs `AssertRegistrationAllowed` first, so `invite_only` and `waitlist`
refuse a stranger before any membership is attempted. An existing account can
still be added in every mode.

Two contracts keep seat limits out of the join code. `SeatGuard::assertCanAdd()`
(`app/Contracts/SeatGuard.php`) is asked before a new membership row, a
reactivation (`ReactivateOrganizationMembership`) and a new invitation
(`CreateOrganizationInvitation`, which the bulk import also calls). The default
`UnlimitedSeatGuard` passes everything. `CreateOrganization`'s owner membership
skips it: an organization always has its owner.

`RecountOrganizationSeats` (`app/Jobs/RecountOrganizationSeats.php`) is queued
after commit and unique per organization, so a bulk change collapses into one
run. It calls `SeatSync::sync()` (`app/Contracts/SeatSync.php`; default
`NullSeatSync`). It is dispatched on join, removal, leave (through removal),
suspension, reactivation, `DeleteAccount`, `DeleteUser` and `ArchiveOrganization`.
A job on a purged organization finds nothing and ends.

With billing on, those defaults are replaced by `PlanSeatGuard` and
`StripeSeatSync` ([[operations/ops-billing]]). What bills: an active membership
of an active, non-deleted user. What does not: a suspended member, a deactivated
or deleted account. A pending invitation holds a seat against the limit but is
not billed until it is accepted.

## Leaving

`POST organization/leave` (`organization-leave.store`) asks for the current
password (`LeaveOrganizationRequest`), is closed to impersonated sessions
(`not-impersonating` in `routes/web.php`), and calls `LeaveOrganization`:

- A personal organization cannot be left (422).
- Removal runs through `RemoveOrganizationMembership`, so the guard applies and
  the member's roles in that organization go.
- The user's `current_organization_id` moves to their oldest other active
  membership, or to null.

## Transferring ownership

`POST organization/ownership-transfer` has the same password and impersonation
rules. `TransferOrganizationOwnership` runs in one transaction under the
organization lock:

1. The actor must hold the owner role, else 422.
2. The target must be a different, active member. The controller reads the
   target through the organization's own memberships, so another organization's
   id is a 404.
3. The configured demotion role must exist in the organization
   (`organizations.transfer_demotion_role`, env
   `ORGANIZATIONS_TRANSFER_DEMOTION_ROLE`, default `Admin`).
4. The target is promoted to owner first, then the actor is demoted. Order
   matters: the demotion runs the last-owner guard, and with the target already
   an owner it sees two.

Each role change writes its own audit entry through
`UpdateOrganizationMembershipRole`.

## Why not one `transfer` flag on the organization

The spec (`todo/specs/adonis-adoption.md`, T05) reused the existing role
machinery instead of adding an owner column. The protected owner role stays the
single source of truth and the two-gate model is unchanged
([[architecture/two-gate-authorization]]). The cost is the ordering rule in step
4.

Proof: `tests/Feature/OrganizationLeaveTest.php`,
`OrganizationOwnershipTransferTest.php` and, for account deletion,
`GdprDeleteTest.php`. See also [[features/organizations]].

A person can also join through a verified email domain, directly or after an approver
says yes; both paths end in `AddOrganizationMember`. See
`wiki/domains/organization-domain-join.md`.
