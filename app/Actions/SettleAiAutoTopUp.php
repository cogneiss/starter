<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AiAutoTopUpStatus;
use App\Models\AiAutoTopUp;
use App\Models\Organization;
use App\Support\OrganizationContext;

/**
 * Credit an automatic top-up whose invoice Stripe has collected. It ignores the
 * row's status, because the money was taken: a late payment on a row already
 * marked failed still grants. The invoice id is the ledger's external reference,
 * so a second call, from the run or a replayed webhook, grants nothing more.
 */
final readonly class SettleAiAutoTopUp
{
    public function __construct(private GrantAiCredits $grant, private OrganizationContext $context) {}

    public function handle(Organization $organization, AiAutoTopUp $topUp, string $invoiceId): void
    {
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
