<?php

declare(strict_types=1);

namespace App\Billing;

use App\Enums\AutoTopUpCharge;
use App\Models\Organization;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use Laravel\Cashier\Cashier;
use Stripe\Exception\CardException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;

/**
 * Thin Cashier adapter. The subscription type is always `default`: an
 * organization has one plan at a time.
 */
final class CashierBillingGateway implements BillingGateway
{
    public const string SUBSCRIPTION = 'default';

    private const string DUPLICATE_METER_EVENT = 'duplicate_meter_event';

    public function checkoutUrl(Organization $organization, string $price, int $quantity, string $successUrl, string $cancelUrl, ?int $trialDays = null, array $meteredPrices = []): string
    {
        $subscription = $organization
            ->newSubscription(self::SUBSCRIPTION, $price)
            ->quantity($quantity);

        // After the quantity: with two lines, quantity() needs a price to know which.
        foreach ($meteredPrices as $meteredPrice) {
            $subscription->meteredPrice($meteredPrice);
        }

        $options = ['success_url' => $successUrl, 'cancel_url' => $cancelUrl, ...$this->taxOptions()];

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
            ...$this->taxOptions(),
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

        if (! $subscription instanceof Subscription) {
            return;
        }

        // A subscription with a usage line has no quantity of its own: name the plan's item.
        $price = null;

        if ($subscription->hasMultiplePrices()) {
            $price = resolve(PlanCatalog::class)->lineFor($subscription)?->price;

            // Rotating a plan price out of config must fail the seat sync, not silently stop seat billing.
            throw_if($price === null, InvalidArgumentException::class, "Subscription {$subscription->stripe_id} has several items and none is a catalog plan price.");
        }

        if (config()->boolean('billing.prorate')) {
            $subscription->updateQuantity($quantity, $price);

            return;
        }

        $subscription->noProrate()->updateQuantity($quantity, $price);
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

    public function reportUsage(Organization $organization, string $eventName, int $quantity, string $identifier, CarbonInterface $at): void
    {
        try {
            $organization->reportMeterEvent($eventName, $quantity, [
                'identifier' => $identifier,
                'timestamp' => $at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            ]);
        } catch (InvalidRequestException $invalidRequestException) {
            // Stripe answers a repeated identifier with a 400, not by dropping it. The
            // first call arrived, so a retry after a crash or timeout has succeeded.
            throw_if($invalidRequestException->getStripeCode() !== self::DUPLICATE_METER_EVENT, $invalidRequestException);
        }
    }

    public function createCreditInvoice(Organization $organization, array $metadata, string $key): ?string
    {
        $stripe = Cashier::stripe();
        $customer = $organization->stripe_id;
        $card = is_string($customer) ? $this->savedCard($organization, $stripe, $customer) : null;

        if ($card === null) {
            return null;
        }

        $params = [
            'customer' => $customer,
            'collection_method' => 'charge_automatically',
            'auto_advance' => false,
            'pending_invoice_items_behavior' => 'exclude',
            'default_payment_method' => $card,
            'metadata' => $metadata,
        ];

        if (Cashier::$calculatesTaxes) {
            $params['automatic_tax'] = ['enabled' => true];
        }

        return $stripe->invoices->create($params, ['idempotency_key' => $key.':invoice'])->id;
    }

    public function finalizeCreditInvoice(Organization $organization, string $invoiceId, string $price, string $key): void
    {
        $stripe = Cashier::stripe();

        $stripe->invoiceItems->create([
            'customer' => (string) $organization->stripe_id,
            'invoice' => $invoiceId,
            'pricing' => ['price' => $price],
        ], ['idempotency_key' => $key.':item']);

        $stripe->invoices->finalizeInvoice($invoiceId, ['auto_advance' => false], ['idempotency_key' => $key.':finalize']);
    }

    public function payInvoice(Organization $organization, string $invoiceId, string $key): AutoTopUpCharge
    {
        $stripe = Cashier::stripe();

        try {
            $invoice = $stripe->invoices->pay($invoiceId, ['off_session' => true], ['idempotency_key' => $key.':pay']);
        } catch (CardException) {
            return AutoTopUpCharge::Refused;
        } catch (InvalidRequestException $invalidRequestException) {
            // Customer credit can pay an invoice when it is finalized, and Stripe then
            // answers a second pay with a 400: ask what became of it before giving up.
            throw_if($stripe->invoices->retrieve($invoiceId)->status !== 'paid', $invalidRequestException);

            return AutoTopUpCharge::Paid;
        }

        return $invoice->status === 'paid' ? AutoTopUpCharge::Paid : AutoTopUpCharge::Processing;
    }

    public function voidInvoice(Organization $organization, string $invoiceId, string $key): bool
    {
        $stripe = Cashier::stripe();

        try {
            $status = $stripe->invoices->retrieve($invoiceId)->status;

            if ($status === 'paid') {
                return false;
            }

            if ($status === 'draft') {
                // Stripe voids finalized invoices only; a draft is deleted. Its item
                // goes first: Stripe does not say whether it would otherwise wait
                // for the customer's next invoice and be billed there.
                foreach ($stripe->invoiceItems->all(['invoice' => $invoiceId])->data as $item) {
                    $stripe->invoiceItems->delete($item->id);
                }

                $stripe->invoices->delete($invoiceId);
            } elseif ($status !== 'void') {
                $stripe->invoices->voidInvoice($invoiceId, [], ['idempotency_key' => $key.':void']);
            }
        } catch (InvalidRequestException $invalidRequestException) {
            // Stripe has no such invoice: nothing was collected and nothing can be.
            throw_if($invalidRequestException->getHttpStatus() !== 404, $invalidRequestException);
        }

        return true;
    }

    /**
     * The card to charge: the subscription's own, then the customer's invoice
     * default, else null.
     */
    private function savedCard(Organization $organization, StripeClient $stripe, string $customer): ?string
    {
        $subscription = $this->subscription($organization);

        if ($subscription instanceof Subscription) {
            $card = $stripe->subscriptions->retrieve($subscription->stripe_id)->default_payment_method;

            if ($card !== null) {
                return is_string($card) ? $card : $card->id;
            }
        }

        $card = $stripe->customers->retrieve($customer)->invoice_settings?->default_payment_method;

        return $card === null || is_string($card) ? $card : $card->id;
    }

    /**
     * Stripe taxes an existing customer on the address given in the session only
     * when told to keep it. Cashier sends the name alone.
     *
     * @return array<string, mixed>
     */
    private function taxOptions(): array
    {
        return Cashier::$calculatesTaxes ? ['customer_update' => ['address' => 'auto']] : [];
    }

    private function subscription(Organization $organization): ?Subscription
    {
        $subscription = $organization->subscription(self::SUBSCRIPTION);

        return $subscription instanceof Subscription ? $subscription : null;
    }
}
