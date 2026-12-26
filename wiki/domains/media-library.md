---
title: Media library
status: current
supersedes: []
code_refs:
    - app/Actions/AttachScannedMedia.php
    - app/Support/PurgeOrganizationMedia.php
    - app/Models/Media.php
    - app/Models/OrganizationMembership.php
    - app/Http/Controllers/MemberAvatarController.php
    - app/Http/Requests/StoreMemberAvatarRequest.php
    - config/media-library.php
    - config/organizations.php
    - tests/Feature/MediaLibraryTest.php
    - tests/Feature/MemberAvatarTest.php
    - tests/Feature/Console/PurgeOrganizationMediaTest.php
updated: 2026-12-26
---

# Media library

Files attached to records go through spatie/laravel-medialibrary, with one
rule on top: a model receives media only through `AttachScannedMedia`.

## The only door

`AttachScannedMedia::handle($model, $upload, $collection)` takes a `TempUpload`,
asks `PromoteTempUpload` for a clean verdict and refuses anything else, so an
unscanned file is treated like an infected one ([[domains/ux-import-and-uploads]]).
The bytes are streamed from the temp disk into the collection, and the temp file
is deleted whether the file was accepted or not. An upload from another
organization than the model's raises `ModelNotFoundException`, a 404. A
convention test in `tests/Feature/MediaLibraryTest.php` fails on any
`addMedia` call under `app/` outside that action.

## Organization scope

`App\Models\Media` extends the package model and uses `BelongsToOrganization`
(`app/Models/Media.php`), so the fail-closed scope covers it. The action binds the
upload's organization while the row is created, which stamps `organization_id`.

## No conversions

The package's conversion and responsive-image jobs are not `OrganizationAware`,
so under the scope a queued conversion would find nothing. No conversions are
registered and `queue_conversions_by_default` is false in
`config/media-library.php`, with a `Known limit:` comment naming the upgrade path:
subclass the package job with `OrganizationAware`, then turn queueing on.

## Addresses

`Media::displayUrl()` returns a signed expiring URL when the disk can sign one
(private disks) and the plain URL otherwise (the public disk, the default).

## First consumer: member avatars

`OrganizationMembership` implements `HasMedia` with a single-file `avatar`
collection (`app/Models/OrganizationMembership.php`; the model also gained a
`two_factor_grace_ends_at` cast, unrelated to media, see [[domains/two-factor-by-role]]). Because the membership is
per organization, the picture is too. `MemberAvatarController` stores and
removes it for the signed-in member's own membership; the members list loads the
`media` relation once per page (`OrganizationMemberResource::scopedQuery`).

Deleting a membership deletes its media by the membership's own key
(`OrganizationMembership::booted`), because the package's own cleanup goes
through the scoped relation and needs a bound organization.

## Purge

`PurgeOrganizationMedia` is registered in `organizations.file_purgers`
([[domains/organization-archive]]). It deletes each row through the model so the
package removes the files; the cascade alone would leave them on disk.
