---
title: Organization domains
status: current
supersedes: []
code_refs:
    - database/migrations/2026_12_26_000200_create_organization_domains_table.php
    - app/Models/OrganizationDomain.php
    - app/Enums/DomainPurpose.php
    - app/Enums/DomainJoinMode.php
    - app/Domains/LooksUpTxtRecords.php
    - app/Domains/NativeTxtLookup.php
    - app/Exceptions/TxtLookupFailed.php
    - app/Domains/AGENTS.md
    - app/Domains/DomainVerifier.php
    - app/Domains/NormalizeDomain.php
    - app/Actions/AddOrganizationDomain.php
    - app/Support/HostClassifier.php
    - app/Actions/VerifyOrganizationDomain.php
    - app/Actions/RemoveOrganizationDomain.php
    - app/Actions/UpdateOrganizationDomainJoin.php
    - app/Auth/Resolvers/DomainOrganizationResolver.php
    - app/Console/Commands/RecheckDomainsCommand.php
    - app/Notifications/OrganizationDomainVerificationLost.php
    - app/Policies/OrganizationDomainPolicy.php
    - app/Http/Controllers/OrganizationDomainController.php
    - app/Http/Controllers/OrganizationDomainVerifyController.php
    - app/Http/Requests/StoreOrganizationDomainRequest.php
    - app/Http/Requests/UpdateOrganizationDomainRequest.php
    - app/Data/OrganizationDomainData.php
    - config/domains.php
updated: 2026-12-26
---

# Organization domains

One table, `organization_domains`, holds every DNS name an organization claims
and proves. Two later features reuse it: email-domain join (purpose `email`) and
custom hosts (purpose `host`). Verifying `acme.com` for email proves nothing about
serving `app.acme.com`, so each name is one row per purpose
(`app/Models/OrganizationDomain.php`, `app/Enums/DomainPurpose.php`).

## The TXT record

A claim gets a random 40-character token. The organization publishes a TXT record
named `<txt_prefix>.<domain>` (default `_starter-verify.acme.com`) whose value is
`starter-verify=<token>`; both strings come from `recordName()` and `recordValue()`
on the model, and the prefix from `config/domains.php`. The settings page shows
both. `DomainVerifier` compares every published string with `hash_equals`
(`app/Domains/DomainVerifier.php`). DNS is only ever read through
`LooksUpTxtRecords`; `NativeTxtLookup` is the one implementation, and tests bind a
fake so nothing touches the network. The system resolver has no per-call timeout
here, which `NativeTxtLookup` records as a known limit.

The `app/Domains` directory carries a generated `app/Domains/AGENTS.md` that sends an
agent to `.ai/rules/domains.md` and the `org-access` skill before it edits there.

## What is accepted

`NormalizeDomain` lower-cases, strips a trailing dot, converts an IDN to punycode
and refuses schemes, ports, paths, credentials, IP addresses and single labels.
`AddOrganizationDomain` also refuses every host `App\Support\HostClassifier` does
not call a custom domain (the `APP_URL` host, `organizations.apex_hosts` and
anything under them), and, for the email purpose, every name in
`domains.public_email_providers`. A repeat claim by the same organization for the
same purpose is refused.

## Uniqueness without squatting

Unverified claims never block another organization: the unique key
`(organization_id, domain, purpose)` is per organization. Only one organization
can hold a verified `(domain, purpose)`, enforced by a partial unique index
(`organization_domains_verified_unique`; a conditional expression key on MySQL).
`VerifyOrganizationDomain` checks across organizations inside `RowSecurity::bypass`
and catches the index violation when two organizations verify in the same second.
A name another organization holds fails with the same message as a missing record,
so the response never reveals the holder. The index is a named exception to the
"unique includes organization_id" rule in `.ai/rules/database.md`.

## Rechecking and loss

Verification is rate limited to `domains.verify_attempts_per_hour` per
organization. `domains:recheck` runs daily across every organization and looks the
record up again for each verified row. A miss adds one to `failed_checks`; a hit
resets it. After `domains.recheck_max_failures` misses in a row the row loses
`verified_at` and every member holding `domains.manage` gets an in-app
notification (`OrganizationDomainVerificationLost`). A resolver that cannot answer
(timeout, SERVFAIL) makes `NativeTxtLookup` throw `TxtLookupFailed`
(`app/Exceptions/TxtLookupFailed.php`, deliberately not the same as "no such record"); the recheck then
only stamps `last_checked_at` and counts no miss, so a DNS outage cannot strip
verification. The recheck loads organizations with trashed rows, so an archived
organization's domain is checked like any other.

## Audit and access

`OrganizationDomain` is in `config/audit.php`, so create, update (verify and loss)
and delete write activity entries. Created and deleted entries store no values and
update entries drop `verification_token` (listed in `audit.redact`), so the token
never reaches the audit table. Access is the `domains.manage` permission plus the
bound organization (`OrganizationDomainPolicy`); another organization's id is a
404 because the lookup runs inside the organization scope.

## Join settings

A verified email domain also carries `join_mode` and `join_role`, edited through
`organization-domain.update` (`UpdateOrganizationDomainJoin`, gated by
`domains.manage`). Only an email domain can join people, and the role must exist in
the organization and not be protected. What those fields do is in
`wiki/domains/organization-domain-join.md`.
