<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\BillingGateway;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final readonly class OpenBillingPortal
{
    public function __construct(private BillingGateway $gateway) {}

    /**
     * Ask Stripe for the customer portal and write one audit entry. An
     * organization with no Stripe customer has nothing to manage yet.
     *
     * @throws ValidationException when the organization has no Stripe customer
     */
    public function handle(Organization $organization, User $actor, string $returnUrl): string
    {
        if (! $organization->hasStripeId()) {
            throw ValidationException::withMessages(['portal' => __('ui.billing.no_customer')]);
        }

        $url = $this->gateway->portalUrl($organization, $returnUrl);

        Activity::query()->create([
            'organization_id' => $organization->id,
            'log_name' => 'audit',
            'description' => 'billing_portal_opened Organization',
            'subject_type' => $organization->getMorphClass(),
            'subject_id' => $organization->getKey(),
            'event' => 'billing_portal_opened',
            'causer_type' => $actor->getMorphClass(),
            'causer_id' => $actor->getKey(),
            'properties' => ['after' => []],
        ]);

        return $url;
    }
}
