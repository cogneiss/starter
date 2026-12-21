<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AccessRequestStatus;
use App\Models\OrganizationAccessRequest;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\RowSecurity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class WithdrawAccessRequest
{
    public function __construct(private OrganizationContext $context) {}

    /**
     * Withdraws the person's own pending request. Someone else's id, or one that
     * does not exist, is a 404 through firstOrFail.
     *
     * @throws ValidationException when the request is already decided
     */
    public function handle(User $user, string $requestId): OrganizationAccessRequest
    {
        // Cross-organization on purpose: the person has no organization bound on this page.
        $found = RowSecurity::bypass(fn (): OrganizationAccessRequest => OrganizationAccessRequest::withoutOrganizationScope()
            ->where('user_id', $user->id)
            ->findOrFail($requestId));

        return $this->context->runAs($found->organization, fn (): OrganizationAccessRequest => DB::transaction(function () use ($found): OrganizationAccessRequest {
            $locked = OrganizationAccessRequest::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['request' => __('ui.access_requests.not_pending')]);
            }

            $locked->forceFill(['status' => AccessRequestStatus::Withdrawn, 'decided_at' => now()])->save();

            return $locked;
        }));
    }
}
