---
title: Email-domain join and access requests
status: current
supersedes: []
code_refs:
    - database/migrations/2026_12_26_000300_create_organization_access_requests_table.php
    - app/Models/OrganizationAccessRequest.php
    - app/Enums/AccessRequestStatus.php
    - app/Actions/DiscoverJoinableOrganizations.php
    - app/Actions/JoinOrganizationByDomain.php
    - app/Actions/RequestOrganizationAccess.php
    - app/Actions/DecideAccessRequest.php
    - app/Actions/WithdrawAccessRequest.php
    - app/Actions/ResolveDomainJoinRole.php
    - app/Actions/UpdateOrganizationDomainJoin.php
    - app/Actions/AddOrganizationMember.php
    - app/Http/Controllers/JoinableOrganizationController.php
    - app/Http/Controllers/OrganizationAccessRequestController.php
    - app/Policies/OrganizationAccessRequestPolicy.php
    - app/Data/JoinableOrganizationData.php
    - app/Data/AccessRequestData.php
    - app/Http/Requests/JoinOrganizationRequest.php
    - app/Http/Requests/DecideAccessRequestRequest.php
    - app/Notifications/OrganizationAccessRequested.php
    - app/Notifications/OrganizationAccessRequestDecided.php
    - config/organizations.php
    - tests/Feature/DomainJoinSignupModeTest.php
updated: 2026-12-26
---

# Email-domain join and access requests

An organization that has verified an email domain (`purpose = email`, see
`wiki/domains/organization-domains.md`) can let people with an address on that
domain join. The domain row carries `join_mode` (`auto` or `request`) and an
optional `join_role`; a domain manager sets both on the domains settings page
(`UpdateOrganizationDomainJoin`). Nothing is offered while `join_mode` is null.

## Who sees an organization

`DiscoverJoinableOrganizations` is the only place that decides. A person qualifies
when their account email is verified and its domain, normalised the same way as a
claim (`NormalizeDomain`: lower case, punycode), equals a verified email domain
exactly. A subdomain of the claimed name does not match. People who already hold a
membership row for the organization, suspended included, are left out, so a domain
join can never lift a suspension (reactivation stays a manager action). The lookup
crosses organizations on purpose and runs inside `RowSecurity::bypass`. The page
(`JoinableOrganizationController`) returns the organization name and logo only,
never a member count. That payload is `app/Data/JoinableOrganizationData.php`, which
holds no count field at all. A manager's request list is
`app/Data/AccessRequestData.php` (name, email, status, dates). Joining validates a
single `domain_id` (`app/Http/Requests/JoinOrganizationRequest.php`) and a decision is
`approve` or `reject` (`app/Http/Requests/DecideAccessRequestRequest.php`).

## Auto and request

- `auto`: `JoinOrganizationByDomain` calls `AddOrganizationMember` with the
  domain's role, so the seat guard applies, and writes a `joined_by_domain`
  activity entry.
- `request`: `RequestOrganizationAccess` creates one pending
  `organization_access_requests` row per person and organization (partial unique
  index) and notifies everyone holding `members.invite`. `DecideAccessRequest`
  locks the row, refuses a decision on anything not pending (so a withdrawn
  request cannot be approved) and refuses a decision by the requester. Approval
  re-runs discovery, so a domain that lost verification, or an address that no
  longer qualifies, blocks it, then joins through `AddOrganizationMember`. A seat
  refusal rolls the decision back and the request stays pending.
  `WithdrawAccessRequest` lets the requester withdraw their own pending request.

The role is the domain's `join_role` while that role exists and is not protected,
otherwise `organizations.default_join_role` (`ResolveDomainJoinRole`). Setting a
protected (owner) role on a domain is refused, so a domain cannot hand out ownership.

## Signup modes

A verified domain never admits registration. In `invite_only` and `waitlist` a
stranger with a matching address gets the same refusal as any other stranger from
`AssertRegistrationAllowed`; domain join is for people who already have an account.
In `open` mode a new person registers through `CreateUser` first, verifies their
address, and then sees the organization. No route, action or parameter feeds a
domain match into the registration check (`tests/Feature/DomainJoinSignupModeTest.php`
runs every mode).

## Access

Approvals sit behind `members.invite` and the bound organization
(`OrganizationAccessRequestPolicy`); another organization's request id is a 404.
The approval screen shows the newest 100 requests of one status. Every request,
decision and join is audited: the model is in `config/audit.php`, and the join
entries are written by the actions. A rejected person has no organization to see
a notification in, so a rejection notification is stored but not shown (known
limit of the per-organization notification filter).
