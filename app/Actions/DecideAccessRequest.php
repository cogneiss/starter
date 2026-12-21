<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AccessRequestStatus;
use App\Models\Activity;
use App\Models\OrganizationAccessRequest;
use App\Models\OrganizationDomain;
use App\Models\User;
use App\Notifications\OrganizationAccessRequestDecided;
use App\Support\OrganizationRoleRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class DecideAccessRequest
{
    public function __construct(
        private DiscoverJoinableOrganizations $discover,
        private AddOrganizationMember $members,
        private ResolveDomainJoinRole $roles,
        private OrganizationRoleRules $roleRules,
    ) {}

    /**
     * Approves or rejects a pending request inside the bound organization. The
     * row is locked, so a request withdrawn a moment ago cannot be approved, and
     * nobody decides their own. Approval re-checks the domain and the address
     * and joins through AddOrganizationMember, so the seat limit applies; a
     * refusal there leaves the request pending.
     *
     * @throws ValidationException
     */
    public function handle(OrganizationAccessRequest $accessRequest, User $decider, bool $approve): OrganizationAccessRequest
    {
        return DB::transaction(function () use ($accessRequest, $decider, $approve): OrganizationAccessRequest {
            $locked = OrganizationAccessRequest::query()->whereKey($accessRequest->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['request' => __('ui.access_requests.not_pending')]);
            }

            if ($locked->user_id === $decider->id) {
                throw ValidationException::withMessages(['request' => __('ui.access_requests.self_decision')]);
            }

            if ($approve) {
                $this->join($locked, $decider);
            }

            $locked->forceFill([
                'status' => $approve ? AccessRequestStatus::Approved : AccessRequestStatus::Rejected,
                'decided_by_id' => $decider->id,
                'decided_at' => now(),
            ])->save();

            $locked->user->notify(new OrganizationAccessRequestDecided($locked->organization->name, $approve));

            if ($approve) {
                Activity::query()->create([
                    'organization_id' => $locked->organization_id,
                    'log_name' => 'audit',
                    'description' => 'joined_by_request OrganizationMembership',
                    'subject_type' => $locked->getMorphClass(),
                    'subject_id' => $locked->getKey(),
                    'event' => 'joined_by_request',
                    'causer_type' => $decider->getMorphClass(),
                    'causer_id' => $decider->getKey(),
                    'properties' => ['after' => ['user_id' => $locked->user_id]],
                ]);
            }

            return $locked;
        });
    }

    private function join(OrganizationAccessRequest $request, User $decider): void
    {
        $offered = $this->discover->handle($request->user)->firstWhere('id', $request->organization_domain_id);

        if (! $offered instanceof OrganizationDomain) {
            throw ValidationException::withMessages(['request' => __('ui.access_requests.stale')]);
        }

        $role = $this->roles->handle($offered);

        try {
            $this->roleRules->assertAssignable($request->organization, $decider, $role);
        } catch (ValidationException $validationException) {
            throw ValidationException::withMessages(['request' => $validationException->errors()['role']]);
        }

        $this->members->handle($request->organization, $request->user, $role);
    }
}
