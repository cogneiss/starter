<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AccessRequestStatus;
use App\Enums\DomainJoinMode;
use App\Models\Organization;
use App\Models\OrganizationAccessRequest;
use App\Models\OrganizationDomain;
use App\Models\User;
use App\Notifications\OrganizationAccessRequested;
use App\Support\OrganizationContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

final readonly class RequestOrganizationAccess
{
    public function __construct(
        private DiscoverJoinableOrganizations $discover,
        private OrganizationContext $context,
    ) {}

    /**
     * Asks the organization that verified the domain to let this person in,
     * when the domain is set to "request". Asking twice returns the pending
     * request: there is one per person and organization.
     *
     * @throws ValidationException when the domain does not offer this person a request
     */
    public function handle(User $user, OrganizationDomain $domain): OrganizationAccessRequest
    {
        $offered = $this->discover->handle($user)->firstWhere('id', $domain->id);

        if (! $offered instanceof OrganizationDomain || $offered->join_mode !== DomainJoinMode::Request) {
            throw ValidationException::withMessages(['domain' => __('ui.domain_join.unavailable')]);
        }

        $organization = $offered->organization;

        return $this->context->runAs($organization, function () use ($user, $offered, $organization): OrganizationAccessRequest {
            try {
                $request = DB::transaction(fn (): OrganizationAccessRequest => OrganizationAccessRequest::query()->create([
                    'organization_id' => $organization->id,
                    'user_id' => $user->id,
                    'organization_domain_id' => $offered->id,
                    'status' => AccessRequestStatus::Pending,
                ]));
            } catch (UniqueConstraintViolationException) {
                // The partial unique index settles a repeat or a double click.
                return OrganizationAccessRequest::query()
                    ->where('user_id', $user->id)
                    ->where('status', AccessRequestStatus::Pending)
                    ->firstOrFail();
            }

            Notification::send($this->approvers($organization), new OrganizationAccessRequested($user->name));

            return $request;
        });
    }

    /**
     * The members holding members.invite in this organization, found in SQL
     * (roles and direct grants) rather than by asking each member in turn. The
     * caller has the organization bound, which scopes the role lookup.
     *
     * @return Collection<int, User>
     */
    private function approvers(Organization $organization): Collection
    {
        return $organization->users()->permission('members.invite')->get();
    }
}
