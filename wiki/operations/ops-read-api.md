---
title: The registry-driven read API
status: current
supersedes: []
code_refs:
    - routes/api.php
    - app/Http/Controllers/Api/CatalogueController.php
    - app/Http/Controllers/Api/ResourceController.php
    - app/Support/ResourceQuery.php
    - app/Support/ResourceFilter.php
    - bootstrap/app.php
    - app/Http/Middleware/EnsureTokenMatchesOrganization.php
    - tests/Feature/ApiResourceTest.php
    - tests/Feature/ApiCatalogueTest.php
    - config/scramble.php
    - config/api.php
    - app/Providers/AppServiceProvider.php
    - app/Http/Middleware/EnsureApiDocsEnabled.php
    - resources/views/vendor/scramble/docs.blade.php
    - tests/Feature/Api/ApiDocsAccessTest.php
    - tests/Browser/ApiDocsTest.php
    - app/Support/ApiDocs/ResourceDocument.php
    - app/Support/ApiDocs/ResourceOperations.php
    - app/Support/ApiDocs/OperationResponses.php
    - app/Support/ApiDocs/OperationParameters.php
    - app/Support/ApiDocs/DataSchema.php
    - app/Support/ApiDocs/RuleSchema.php
    - tests/Feature/Api/ApiDocsCoverageTest.php
updated: 2026-12-26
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

## Generated docs

`dedoc/scramble` reads the `api/v1` routes and serves an OpenAPI 3.1 document at
`GET /docs/api.json` and a Stoplight Elements page at `GET /docs/api`
(`app/Providers/AppServiceProvider.php`, `config/scramble.php`). The routes
above are generic, so inference would only describe `{resource}`. They are kept
out with `#[ExcludeRouteFromDocs]` on the three API controllers, and
`app/Support/ApiDocs/ResourceDocument.php` writes the paths from the resource
registry instead: the catalogue, list and show for every resource, and create,
change and delete for a `WritableResource`. A new resource is documented with no
other step, and a pruned one disappears. The operations are built in
`app/Support/ApiDocs/ResourceOperations.php`, their parameters in
`app/Support/ApiDocs/OperationParameters.php` and their responses, with the error
body, in `app/Support/ApiDocs/OperationResponses.php`.

- Rows come from the resource's Data class
  (`app/Support/ApiDocs/DataSchema.php`). Hidden properties are left out. A lazy
  or `Optional` property is named in the schema's description, not listed, as
  it is absent from a plain response (`invited_by` without
  `include=invitedBy`). A union, a map or an untyped array is documented as any
  value.
- Request bodies come from `storeRules()` and `updateRules()`, typed by
  Scramble's rule converter (`app/Support/ApiDocs/RuleSchema.php`).
- Filter parameters document the shape of a value, not the choices, which differ
  per organization. A single-value filter is `f[<key>]`. A multi-select filter is
  `f[<key>][]`, repeated once per value: the API ignores a bare `f[<key>]=value`
  for it (`app/Support/ResourceFilter.php`).
- An `id` path parameter has `format: uuid` when the resource's model uses
  `HasUuids`.
- Operations have no summary or `operationId`, so the page lists them by path.

`tests/Feature/Api/ApiDocsCoverageTest.php` compares the document with the
registry and with real responses. No OpenAPI file is committed, so nothing can
go stale.

Both routes run `web`, `auth`, `two-factor`, `can:viewApiDocs` and Scramble's
`RestrictedDocsAccess`. The gate `viewApiDocs` allows any active account.
`RestrictedDocsAccess` skips the gate in the `local` environment, which is why
`can:viewApiDocs` sits in front of it: the gate is asked in every environment
(`config/scramble.php`).
`API_DOCS_ENABLED=false` turns both into a 404
for guests too: `bootstrap/app.php` puts that middleware ahead of
authentication in the priority list, so a guest is not redirected to sign in
(`app/Http/Middleware/EnsureApiDocsEnabled.php`, `config/api.php`,
`tests/Feature/Api/ApiDocsAccessTest.php`).

Choices in `config/scramble.php` that differ from the package's defaults:

- No document cache store. The package reads a cached document on each request
  but writes one only from `scramble:cache`, with no expiry, so a warmed entry
  would outlive a change to the registry. Generation runs per request instead.
- Dev tools stay off unless `SCRAMBLE_DEV_TOOLS` is set. The package's default
  follows `APP_DEBUG`.
- "Try it" sends no cookies, so it calls the API with the token typed into the
  page and never with the reader's session.
- "Try it" keeps the token in memory only. Elements would save it in
  `localStorage`, where it would outlive sign-out, so the published view removes
  any `TryIt_` keys and drops later writes to them
  (`tests/Browser/ApiDocsTest.php`). A reload asks for the token again.

The published view (`resources/views/vendor/scramble/docs.blade.php`) pins
Elements 8.4.2 from unpkg with integrity hashes; [[operations/ops-csp]] covers
what the policy needs for it.
