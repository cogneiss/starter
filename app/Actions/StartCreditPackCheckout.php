<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\BillingGateway;
use App\Billing\CreditPack;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\User;

final readonly class StartCreditPackCheckout
{
    public function __construct(private BillingGateway $gateway) {}

    /**
     * Ask Stripe for a hosted payment Checkout page for the pack and write one
     * audit entry. The pack key travels as session metadata so the webhook can
     * grant the credit; the return URL is fixed by the caller, never request input.
     */
    public function handle(Organization $organization, User $actor, CreditPack $pack, string $returnUrl): string
    {
        $url = $this->gateway->paymentCheckoutUrl($organization, $pack->stripePrice, ['credit_pack' => $pack->key], $returnUrl, $returnUrl);

        Activity::query()->create([
            'organization_id' => $organization->id,
            'log_name' => 'audit',
            'description' => 'billing_pack_checkout_started Organization',
            'subject_type' => $organization->getMorphClass(),
            'subject_id' => $organization->getKey(),
            'event' => 'billing_pack_checkout_started',
            'causer_type' => $actor->getMorphClass(),
            'causer_id' => $actor->getKey(),
            'properties' => ['after' => [
                'pack' => $pack->key,
                'credit_micros' => $pack->creditMicros,
            ]],
        ]);

        return $url;
    }
}
