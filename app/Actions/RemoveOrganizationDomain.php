<?php

declare(strict_types=1);

namespace App\Actions;

use App\Auth\Resolvers\DomainOrganizationResolver;
use App\Models\OrganizationDomain;

final readonly class RemoveOrganizationDomain
{
    public function handle(OrganizationDomain $domain): void
    {
        $domain->delete();

        DomainOrganizationResolver::forget($domain->domain);
    }
}
