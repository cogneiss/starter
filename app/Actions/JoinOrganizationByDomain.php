<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\DomainJoinMode;
use App\Models\Activity;
use App\Models\OrganizationDomain;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class JoinOrganizationByDomain
{
    public function __construct(
        private DiscoverJoinableOrganizations $discover,
        private AddOrganizationMember $members,
        private OrganizationContext $context,
        private ResolveDomainJoinRole $roles,
    ) {}

    /**
     * Joins an existing account to the organization that verified the domain,
     * when the domain is set to join automatically. The seat guard applies
     * because the membership is made by AddOrganizationMember.
     *
     * @throws ValidationException when the domain does not offer this person an automatic join
     */
    public function handle(User $user, OrganizationDomain $domain): OrganizationMembership
    {
        $offered = $this->discover->handle($user)->firstWhere('id', $domain->id);

        if (! $offered instanceof OrganizationDomain || $offered->join_mode !== DomainJoinMode::Auto) {
            throw ValidationException::withMessages(['domain' => __('ui.domain_join.unavailable')]);
        }

        $organization = $offered->organization;

        return DB::transaction(function () use ($user, $offered, $organization): OrganizationMembership {
            $membership = $this->members->handle($organization, $user, $this->roles->handle($offered));

            $this->context->runAs($organization, function () use ($user, $membership, $offered): void {
                Activity::query()->create([
                    'organization_id' => $membership->organization_id,
                    'log_name' => 'audit',
                    'description' => 'joined_by_domain OrganizationMembership',
                    'subject_type' => $membership->getMorphClass(),
                    'subject_id' => $membership->getKey(),
                    'event' => 'joined_by_domain',
                    'causer_type' => $user->getMorphClass(),
                    'causer_id' => $user->getKey(),
                    'properties' => ['after' => ['domain' => $offered->domain, 'mode' => 'auto']],
                ]);
            });

            return $membership;
        });
    }
}
