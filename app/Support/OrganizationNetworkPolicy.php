<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Organization;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Whether an address may reach an organization. An empty or missing list
 * allows every address.
 */
final readonly class OrganizationNetworkPolicy
{
    public function restricts(Organization $organization): bool
    {
        return ($organization->allowed_ip_ranges ?? []) !== [];
    }

    public function allows(Organization $organization, ?string $ip): bool
    {
        if (! $this->restricts($organization)) {
            return true;
        }

        return $this->contains(array_column($organization->allowed_ip_ranges ?? [], 'cidr'), $ip);
    }

    /**
     * @param  list<string>  $cidrs
     */
    public function contains(array $cidrs, ?string $ip): bool
    {
        return $ip !== null && IpUtils::checkIp($ip, $cidrs);
    }
}
