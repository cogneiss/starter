<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Organization;
use App\Models\Role;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The security settings page: the saved policy, the address the request came
 * from (so the form can warn before a lockout) and the bounds the timeout is
 * validated against.
 */
#[TypeScript('OrganizationSecurity')]
final class OrganizationSecurityData extends Data
{
    /**
     * @param  list<OrganizationIpRangeData>  $allowed_ip_ranges
     * @param  list<TwoFactorRoleData>  $two_factor_roles
     */
    public function __construct(
        public array $allowed_ip_ranges,
        public ?int $idle_timeout_minutes,
        public ?string $current_ip,
        public int $idle_timeout_min,
        public int $idle_timeout_max,
        public int $session_lifetime_minutes,
        public array $two_factor_roles,
        public int $two_factor_grace_days,
        public bool $two_factor_required_for_all,
    ) {}

    public static function fromModel(Organization $organization, ?string $currentIp): self
    {
        $min = config()->integer('organizations.idle_timeout_bounds.min');
        $max = config()->integer('organizations.idle_timeout_bounds.max');

        return new self(
            allowed_ip_ranges: array_map(
                fn (array $range): OrganizationIpRangeData => new OrganizationIpRangeData($range['cidr'], $range['label']),
                $organization->allowed_ip_ranges ?? [],
            ),
            idle_timeout_minutes: $organization->idle_timeout_minutes,
            current_ip: $currentIp,
            idle_timeout_min: $min,
            idle_timeout_max: $max,
            session_lifetime_minutes: config()->integer('session.lifetime'),
            two_factor_roles: array_values(Role::query()
                ->where('organization_id', $organization->id)
                ->orderBy('name')
                ->get()
                ->map(fn (Role $role): TwoFactorRoleData => new TwoFactorRoleData($role->id, $role->name, $role->requires_two_factor))
                ->all()),
            two_factor_grace_days: $organization->two_factor_grace_days,
            two_factor_required_for_all: $organization->require_two_factor,
        );
    }
}
