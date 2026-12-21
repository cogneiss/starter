<?php

declare(strict_types=1);

use App\Support\PurgeOrganizationExportFiles;
use App\Support\PurgeOrganizationLogo;
use App\Support\PurgeOrganizationMedia;
use App\Support\PurgeTempUploadFiles;

return [

    /*
    |--------------------------------------------------------------------------
    | Strict Scoping
    |--------------------------------------------------------------------------
    |
    | When true, querying an organization-scoped model without a resolved
    | organization throws instead of returning rows. Only turn this off while
    | migrating an existing database, and turn it back on afterwards.
    |
    */

    'strict' => env('ORGANIZATIONS_STRICT', true),

    /*
    |--------------------------------------------------------------------------
    | Resolver
    |--------------------------------------------------------------------------
    |
    | How the current organization is resolved for a request.
    |
    | Supported: "session", "subdomain", "single", "domain"
    |
    */

    'resolver' => env('ORGANIZATIONS_RESOLVER', 'session'),

    /*
    |--------------------------------------------------------------------------
    | Reserved Slugs
    |--------------------------------------------------------------------------
    |
    | Host labels and names an organization slug may never take, on top of
    | every first path segment of a registered route. A reserved slug is
    | refused on rename and skipped when one is generated on create.
    |
    */

    'reserved_slugs' => [
        'www', 'api', 'admin', 'app', 'mail', 'mcp', 'docs', 'status', 'static',
        'assets', 'cdn', 'help', 'support', 'billing', 'login', 'register', 'settings',
    ],

    /*
    |--------------------------------------------------------------------------
    | Apex Hosts
    |--------------------------------------------------------------------------
    |
    | Hosts that are the application itself rather than an organization. The
    | host of app.url is always one; list the others here (a www. host, a
    | marketing host). An organization subdomain is exactly one label left of
    | an apex host. See App\Support\HostClassifier.
    |
    */

    'apex_hosts' => [],

    /*
    |--------------------------------------------------------------------------
    | Archive Retention
    |--------------------------------------------------------------------------
    |
    | Days an archived organization can still be restored. After that
    | `organizations:purge-archived` force-deletes it and the cascades remove
    | its data.
    |
    */

    'archive_retention_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Ownership Transfer Demotion Role
    |--------------------------------------------------------------------------
    |
    | The role the former owner takes when ownership is transferred. Roles carry
    | no stable key beyond their name, so the name is configured here. A transfer
    | is refused with a validation error when the organization has no such role.
    |
    */

    'transfer_demotion_role' => env('ORGANIZATIONS_TRANSFER_DEMOTION_ROLE', 'Admin'),

    /*
    |--------------------------------------------------------------------------
    | Default Join Role
    |--------------------------------------------------------------------------
    |
    | The role a person gets when they join through a verified email domain and
    | the domain names no role of its own. Roles carry no stable key beyond their
    | name, so the name is configured here.
    |
    */

    'default_join_role' => env('ORGANIZATIONS_DEFAULT_JOIN_ROLE', 'Member'),

    /*
    |--------------------------------------------------------------------------
    | File Purgers
    |--------------------------------------------------------------------------
    |
    | Classes implementing App\Contracts\PurgesOrganizationFiles. Each deletes
    | the stored files one feature keeps for an organization, before the purge
    | removes the rows that name them.
    |
    */

    'file_purgers' => [
        PurgeTempUploadFiles::class,
        PurgeOrganizationLogo::class,
        PurgeOrganizationExportFiles::class,
        PurgeOrganizationMedia::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Idle Timeout Bounds
    |--------------------------------------------------------------------------
    |
    | The smallest and largest number of minutes an organization may set as its
    | idle timeout. The session lifetime still caps the effective value.
    |
    */

    'idle_timeout_bounds' => ['min' => 5, 'max' => 1440],

    /*
    |--------------------------------------------------------------------------
    | Data export
    |--------------------------------------------------------------------------
    |
    | Where an organization's data export zip is stored, and how many days it
    | stays downloadable before organizations:prune-exports deletes it.
    |
    */

    'export_disk' => 'local',

    'export_retention_days' => 7,

    /*
    | Minutes an export may sit in pending or building before
    | organizations:prune-exports marks it failed.
    */

    'export_stale_after_minutes' => 120,

];
