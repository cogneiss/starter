---
title: The registry-driven read API
status: current
supersedes: []
code_refs:
    - routes/api.php
    - app/Http/Controllers/Api/CatalogueController.php
    - app/Http/Controllers/Api/ResourceController.php
    - app/Support/ResourceQuery.php
    - app/Http/Middleware/EnsureTokenMatchesOrganization.php
    - tests/Feature/ApiResourceTest.php
    - tests/Feature/ApiCatalogueTest.php
updated: 2026-12-21
---

# The registry-driven read API

`/api/v1` is a JSON surface over the resource spine: every registered resource can be read, and the writable ones can be written ([[operations/ops-write-api]]). It exposes
exactly the resources the registry registers — nothing is listed by hand, so a
new `app:make-resource` model appears on the API the moment its adapter
exists, and nothing else ever does.

## Routes

Three routes, all behind `auth:sanctum`,
`EnsureTokenMatchesOrganization`, request logging and the rate tier:

- `GET /api/v1` — the catalogue: which resources exist and what the token may
  read.
- `GET /api/v1/{resource}` — a paginated index.
- `GET /api/v1/{resource}/{id}` — one record.

## Scoping

The organization comes from the token ([[operations/ops-api-tokens]]), and the
query is scoped before it runs. A foreign id — a record that belongs to
another organization — answers 404, indistinguishable from an id that never
existed. There is no 403 to enumerate against. A request that names a
different organization by header, input, query string or subdomain is a 404
too, before the token's own organization is bound
(`app/Http/Middleware/EnsureTokenMatchesOrganization.php`).

Every resource is readable. Only a resource that implements `WritableResource`
can also be written, and then through the same routes and token pipeline;
[[operations/ops-write-api]] covers the write side. A list or a single record
accepts `include=<relation>` for the relations the resource allows
(`ResourceContract::includes()`, parsed in `app/Support/ResourceQuery.php`);
organization invitations allow `invitedBy`, which adds `invited_by` to the row.
The catalogue lists each resource's `includes` and, for a writable one, its
`write_ability`.

Every request lands in the usage log — [[operations/ops-usage-and-limits]].

The `/api/v1` group now also runs `EnforceOrganizationNetworkPolicy`, after the
token-organization check and before logging, so an organization's IP allowlist
applies to API calls with no exemption ([[domains/organization-network-policy]]).
