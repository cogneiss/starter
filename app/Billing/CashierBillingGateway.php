<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Organization;
use App\Models\Subscription;

/**
 * Thin Cashier adapter. The subscription type is always `default`: an
 * organization has one plan at a time.
 */
final class CashierBillingGateway implements BillingGateway
{
    public const string SUBSCRIPTION = 'default';

    public function checkoutUrl(Organization $organization, string $price, int $quantity, string $successUrl, string $cancelUrl, ?int $trialDays = null): string
    {
        $subscription = $organization
            ->newSubscription(self::SUBSCRIPTION, $price)
            ->quantity($quantity);
        $options = ['success_url' => $successUrl, 'cancel_url' => $cancelUrl];

        if ($trialDays !== null) {
            $subscription->trialDays($trialDays);
            // Never `pause`: Cashier would count a paused trial as active.
            $options['subscription_data'] = ['trial_settings' => ['end_behavior' => ['missing_payment_method' => 'cancel']]];
        }

        $checkout = $subscription->checkout($options);

        return (string) $checkout->asStripeCheckoutSession()->url;
    }

    public function paymentCheckoutUrl(Organization $organization, string $price, array $metadata, string $successUrl, string $cancelUrl): string
    {
        $checkout = $organization->checkout([$price => 1], [
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => $metadata,
        ]);

        return (string) $checkout->asStripeCheckoutSession()->url;
    }

    public function portalUrl(Organization $organization, string $returnUrl): string
    {
        return $organization->billingPortalUrl($returnUrl);
    }

    public function updateQuantity(Organization $organization, int $quantity): void
    {
        $subscription = $this->subscription($organization);

        if (config()->boolean('billing.prorate')) {
            $subscription?->updateQuantity($quantity);

            return;
        }

        $subscription?->noProrate()->updateQuantity($quantity);
    }

    public function cancelNow(Organization $organization): void
    {
        $subscription = $this->subscription($organization);

        // Archiving cancels at the period end and retention usually outlasts
        // it, so at purge time the subscription has typically ended already.
        if ($subscription instanceof Subscription && ! $subscription->ended()) {
            $subscription->cancelNow();
        }
    }

    public function cancelAtPeriodEnd(Organization $organization): void
    {
        $subscription = $this->subscription($organization);

        if ($subscription instanceof Subscription && ! $subscription->onGracePeriod()) {
            $subscription->cancel();
        }
    }

    public function resume(Organization $organization): void
    {
        $subscription = $this->subscription($organization);

        if ($subscription instanceof Subscription && $subscription->onGracePeriod()) {
            $subscription->resume();
        }
    }

    private function subscription(Organization $organization): ?Subscription
    {
        $subscription = $organization->subscription(self::SUBSCRIPTION);

        return $subscription instanceof Subscription ? $subscription : null;
    }
}
