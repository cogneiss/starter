<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AiAutoTopUpStatus;
use App\Models\AiAutoTopUp;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Log;

/**
 * Credit an automatic top-up whose invoice Stripe has collected. It ignores the
 * row's status, because the money was taken: a late payment on a row already
 * marked failed still grants. The invoice id is the ledger's external reference,
 * so a second call, from the run or a replayed webhook, grants nothing more.
 * An invoice other than the one the row holds grants nothing: one attempt is
 * one invoice.
 */
final readonly class SettleAiAutoTopUp
{
    public function __construct(private GrantAiCredits $grant, private OrganizationContext $context) {}

    public function handle(Organization $organization, AiAutoTopUp $topUp, string $invoiceId): void
    {
        if ($topUp->stripe_invoice_id !== null && $topUp->stripe_invoice_id !== $invoiceId) {
            Log::warning('An automatic top-up was named by an invoice it does not hold.', ['top_up' => $topUp->id]);

            return;
        }

        $this->grant->handle($organization, $topUp->credit_micros, "auto_top_up:{$topUp->pack}", null, $invoiceId);

        $this->context->runAs($organization, function () use ($topUp, $invoiceId): void {
            $topUp->forceFill([
                'status' => AiAutoTopUpStatus::Succeeded,
                'stripe_invoice_id' => $invoiceId,
                'failure_reason' => null,
                'settled_at' => $topUp->settled_at ?? now(),
            ])->save();
        });
    }
}
