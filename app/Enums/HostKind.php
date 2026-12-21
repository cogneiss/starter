<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a request host is, relative to the application's apex hosts.
 */
enum HostKind: string
{
    case Apex = 'apex';
    case OrganizationSubdomain = 'organization_subdomain';
    case CustomDomain = 'custom_domain';
    case Unknown = 'unknown';
}
