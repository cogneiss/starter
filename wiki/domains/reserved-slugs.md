---
title: Reserved organization slugs
status: current
supersedes: []
code_refs:
    - app/Support/ReservedSlugs.php
    - app/Rules/NotReservedSlug.php
    - app/Actions/CreateOrganization.php
    - app/Http/Requests/UpdateOrganizationRequest.php
    - app/Auth/Resolvers/SubdomainOrganizationResolver.php
    - config/organizations.php
    - tests/Unit/Rules/NotReservedSlugTest.php
    - tests/Feature/ReservedSlugTest.php
    - todo/specs/adonis-adoption.md
updated: 2026-12-26
---

# Reserved organization slugs

An organization's slug becomes a URL segment or, with the subdomain resolver, a
host label. A slug of `admin` or `docs` would collide with something the
application already serves. Three places enforce the list, and all three read it
from `ReservedSlugs`.

## What is reserved

`ReservedSlugs::all()` is the union of two sources, computed on each call:

- `config('organizations.reserved_slugs')` in `config/organizations.php`: host
  labels that are not routes, such as `www`, `api`, `mail`, `cdn` and `status`.
- The first path segment of every registered route, skipping routes that start
  with a parameter.

The second source is the reason no one maintains a list by hand. A route added
tomorrow reserves its own name the day it is registered. Matching lower-cases
both sides, so `Admin` is as reserved as `admin`.

## Where it applies

- Rename: `UpdateOrganizationRequest` adds the `NotReservedSlug` rule, so a
  reserved slug is a 422 with the `ui.reserved_slug.message` text. The same
  request now also validates the two brand colours ([[domains/ux-branding]]); that
  does not touch the slug rule.
- Create: `CreateOrganization` generates the slug and keeps counting upward while
  the candidate is reserved or already taken (taken includes soft-deleted
  organizations, so an archived organization keeps its slug).
- Resolve: `SubdomainOrganizationResolver` returns no organization for a
  reserved host label. This is the guard for a row that was already in the
  database before the list grew: it cannot capture `admin.example.test`.

## Why it is shaped this way

A static list in config alone goes stale, and the spec
(`todo/specs/adonis-adoption.md`, task T02) rejected it for that reason. A
route-derived list alone misses host labels like `www` that have no route. The
union covers both, and the resolver guard means the validation rule is not the
only line of defence.

Proof: `tests/Unit/Rules/NotReservedSlugTest.php` and
`tests/Feature/ReservedSlugTest.php`. See also [[domains/organization-resolvers]].
