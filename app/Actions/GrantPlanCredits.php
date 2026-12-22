<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\PlanCatalog;
use App\Models\Organization;

/**
 * Grant the AI credit a paid invoice buys. The plan comes from the invoice line's
 * price, never from CurrentPlan (cached), and the invoice id is the idempotency
 * reference. Seat quantity does not change the amount. A `subscription_update`
 * invoice (a plan or interval switch) grants only when one of its lines is a
 * positive, non-proration charge, so a seat-change proration grants nothing.
 * An invoice with a subtotal of 0 is a trial's first and grants nothing;
 * GrantTrialCredits covers the trial. `amount_paid` is not read: a discounted or
 * balance-paid invoice still earns the grant.
 */
final readonly class GrantPlanCredits
{
    private const array GRANTING_REASONS = ['subscription_create', 'subscription_cycle'];

    public function __construct(private PlanCatalog $catalog, private GrantAiCredits $grant) {}

    /**
     * @param  array<string, mixed>  $invoice
     */
    public function handle(Organization $organization, array $invoice): bool
    {
        $invoiceId = $invoice['id'] ?? null;
        $reason = $invoice['billing_reason'] ?? null;

        if (! is_string($invoiceId) || $invoiceId === '' || ! is_string($reason)) {
            return false;
        }

        // Known limit: a plan priced at zero gets no grant either. The upgrade
        // path is to read the subscription's trial dates for the invoice.
        if (($invoice['subtotal'] ?? null) === 0) {
            return false;
        }

        $price = match (true) {
            in_array($reason, self::GRANTING_REASONS, true) => $this->linePrice(data_get($invoice, 'lines.data.0')),
            $reason === 'subscription_update' => $this->switchPrice($invoice),
            default => null,
        };

        if ($price === null) {
            return false;
        }

        $plan = $this->catalog->forPrice($price);
        $interval = $plan?->intervalForPrice($price);
        $micros = $interval === null ? 0 : $plan->aiCreditMicros($interval);

        if ($micros <= 0) {
            return false;
        }

        $this->grant->handle($organization, $micros, "plan:{$plan->key}:{$interval}", null, $invoiceId);

        return true;
    }

    /**
     * The price of the first positive, non-proration line of an update invoice.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function switchPrice(array $invoice): ?string
    {
        $lines = data_get($invoice, 'lines.data');

        foreach (is_array($lines) ? $lines : [] as $line) {
            if (data_get($line, 'proration') === false && is_int($amount = data_get($line, 'amount')) && $amount > 0) {
                return $this->linePrice($line);
            }
        }

        return null;
    }

    private function linePrice(mixed $line): ?string
    {
        $price = data_get($line, 'price.id', data_get($line, 'pricing.price_details.price'));

        return is_string($price) ? $price : null;
    }
}
