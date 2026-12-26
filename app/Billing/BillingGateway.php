<?php

declare(strict_types=1);

namespace App\Billing;

use App\Enums\AutoTopUpCharge;
use App\Models\Organization;
use Carbon\CarbonInterface;

/**
 * Every outgoing call to Stripe goes through this contract, so a test binds
 * the fake and no suite ever reaches the network.
 */
interface BillingGateway
{
    /**
     * A hosted Checkout URL that starts a subscription on the price, with a free
     * trial of `$trialDays` when given. Each of `$meteredPrices` joins the
     * subscription as a usage line with no quantity.
     *
     * @param  list<string>  $meteredPrices
     */
    public function checkoutUrl(Organization $organization, string $price, int $quantity, string $successUrl, string $cancelUrl, ?int $trialDays = null, array $meteredPrices = []): string;

    /**
     * A hosted Checkout URL for a one-off payment of one unit of the price. The
     * metadata comes back on the completed session.
     *
     * @param  array<string, string>  $metadata
     */
    public function paymentCheckoutUrl(Organization $organization, string $price, array $metadata, string $successUrl, string $cancelUrl): string;

    /**
     * The customer portal URL, where the owner changes the card or cancels.
     */
    public function portalUrl(Organization $organization, string $returnUrl): string;

    public function updateQuantity(Organization $organization, int $quantity): void;

    public function cancelNow(Organization $organization): void;

    public function cancelAtPeriodEnd(Organization $organization): void;

    /**
     * Undo a cancellation that is still inside its grace period.
     */
    public function resume(Organization $organization): void;

    /**
     * Send one meter event. Stripe drops a repeat of `$identifier` for 24 hours,
     * so a retry within that window with the same value counts once.
     */
    public function reportUsage(Organization $organization, string $eventName, int $quantity, string $identifier, CarbonInterface $at): void;

    /**
     * An empty draft invoice, to be collected from the card the organization
     * already has on file, or null when it has none and nothing was created.
     * Store the id before `finalizeCreditInvoice`, so that a crash in between
     * leaves an invoice that can still be found. Stripe collects nothing until
     * `payInvoice`. Each Stripe call carries an idempotency key built from
     * `$key`, so a retry with the same key repeats nothing.
     *
     * @param  array<string, string>  $metadata
     */
    public function createCreditInvoice(Organization $organization, array $metadata, string $key): ?string;

    /**
     * Put one unit of the price on the draft and finalize it. Call it again
     * with the same key on every retry before `payInvoice`: a stored invoice id
     * does not prove that this step was reached.
     */
    public function finalizeCreditInvoice(Organization $organization, string $invoiceId, string $price, string $key): void;

    /**
     * Collect the invoice from the saved card with nobody present. A decline,
     * or a bank asking for authentication, is `Refused`; any other failure is
     * thrown because the outcome is unknown.
     */
    public function payInvoice(Organization $organization, string $invoiceId, string $key): AutoTopUpCharge;

    /**
     * Void an invoice nobody will collect, or delete it while it is a draft.
     * False when it was paid already, true when it is gone now or was before.
     */
    public function voidInvoice(Organization $organization, string $invoiceId, string $key): bool;
}
