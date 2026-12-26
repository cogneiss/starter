---
title: Organization logo
status: current
supersedes: []
code_refs:
    - app/Http/Controllers/OrganizationLogoController.php
    - app/Http/Requests/StoreOrganizationLogoRequest.php
    - app/Actions/UpdateOrganizationLogo.php
    - app/Support/GdAvailability.php
    - app/Models/Organization.php
    - app/Support/PurgeOrganizationLogo.php
    - app/Data/OrganizationData.php
    - config/organizations.php
    - database/migrations/2026_12_23_000300_add_logo_path_to_organizations_table.php
    - tests/Feature/OrganizationLogoTest.php
updated: 2026-12-26
---

# Organization logo

An organization can upload a logo on its settings page. With none, the interface
shows initials (`organizations.logo_path` is null). The same settings model
(`app/Models/Organization.php`) also carries the brand colours
([[domains/ux-branding]]) and `two_factor_grace_days`
([[domains/two-factor-by-role]]); neither touches the logo.

## Upload path

The file goes through the same quarantine as imports; nothing is invented for it
([[domains/ux-import-and-uploads]]).

1. `StoreOrganizationLogoRequest` accepts PNG, JPEG or WebP only, at most 1 MB and
   1024 by 1024 pixels. The type is checked against the file's bytes
   (`mimetypes:`), not its name. SVG is refused because it can carry script.
2. `OrganizationLogoController::store` needs the `update` ability on the
   organization (a foreign organization is not reachable). It stores a
   `TempUpload` and runs `ScanTempUpload` synchronously.
3. `UpdateOrganizationLogo` copies the bytes to the public disk at
   `organization-logos/<organization id>/<random>.<ext>` only after
   `PromoteTempUpload` returns true, then deletes the temp file. A refusal or an
   unscanned file raises a validation error on `logo`.
4. The previous file is deleted on replace and on remove.

With the null scanner the file is promoted on trust, the same as imports.

## Known limits

- Without the GD extension the bytes are stored as uploaded, metadata included;
  with GD the image is re-encoded, which strips it (`UpdateOrganizationLogo`
  docblock). `app/Support/GdAvailability.php` answers whether GD is loaded, as a class
  so a test can bind it off instead of shadowing a function.
- The scan runs inside the request. That is fine for a file of at most 1 MB; a
  slow remote scanner would want a queued scan and a pending state
  (`OrganizationLogoController` comment).

## Cleanup and export

`Organization::logoUrl()` returns the public URL. The file leaves with the
organization: `PurgeOrganizationLogo` is registered in
`organizations.file_purgers` ([[domains/organization-archive]]), and the logo is
copied into the organization export ([[operations/ops-org-export]]).

Proof: `tests/Feature/OrganizationLogoTest.php` covers SVG refused, oversize,
unscanned not promoted, infected refused, replace deleting the old file and
remove.
