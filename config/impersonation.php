<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Customer Grant
    |--------------------------------------------------------------------------
    |
    | When true, platform staff can only impersonate a user in an organization
    | that has an active support access grant, and the impersonation ends the
    | moment the grant expires, is revoked, or the session moves to an
    | organization without one.
    |
    */

    // Fails closed: only a plain false switches the grant off; an empty value or
    // a typo keeps it required.
    'require_customer_grant' => filter_var(env('IMPERSONATION_REQUIRE_CUSTOMER_GRANT') === '' ? true : env('IMPERSONATION_REQUIRE_CUSTOMER_GRANT', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    /*
    |--------------------------------------------------------------------------
    | Grant Maximum
    |--------------------------------------------------------------------------
    |
    | The longest a single support access grant may last, in hours.
    |
    */

    'grant_max_hours' => 72,

];
