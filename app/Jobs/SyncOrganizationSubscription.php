<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Billing\BillingGateway;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Tells Stripe what happened to an archived or restored organization: cancel
 * at the end of the paid period, or resume while that period still runs. It is
 * queued after the commit, so Stripe is never told about a change that rolled back.
 */
final class SyncOrganizationSubscription implements ShouldQueue
{
    use Queueable;

    public const string CANCEL_AT_PERIOD_END = 'cancel_at_period_end';

    public const string RESUME = 'resume';

    public function __construct(
        private readonly string $organizationId,
        private readonly string $action,
    ) {
        $this->afterCommit();
    }

    public function handle(BillingGateway $gateway): void
    {
        // An archived organization is soft-deleted, and still has a subscription to settle.
        $organization = Organization::withTrashed()->findOrFail($this->organizationId);

        OrganizationContext::run($organization, function () use ($gateway, $organization): void {
            match ($this->action) {
                self::RESUME => $gateway->resume($organization),
                default => $gateway->cancelAtPeriodEnd($organization),
            };
        });
    }
}
