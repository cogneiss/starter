<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AiAutoTopUpStatus;
use App\Models\AiAutoTopUp;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\DB;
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

    /**
     * The organization is locked before the row, as in the run, and the row is
     * read again: the caller's copy may be older than another worker's answer.
     */
    public function handle(Organization $organization, AiAutoTopUp $topUp, string $invoiceId): void
    {
        $this->context->runAs($organization, fn () => DB::transaction(function () use ($organization, $topUp, $invoiceId): void {
            Organization::withTrashed()->whereKey($organization->getKey())->lockForUpdate()->first();
            $row = AiAutoTopUp::query()->whereKey($topUp->getKey())->lockForUpdate()->firstOrFail();

            if ($row->stripe_invoice_id !== null && $row->stripe_invoice_id !== $invoiceId) {
                Log::warning('An automatic top-up was named by an invoice it does not hold.', ['top_up' => $row->id]);

                return;
            }

            $this->grant->handle($organization, $row->credit_micros, "auto_top_up:{$row->pack}", null, $invoiceId);

            $row->forceFill([
                'status' => AiAutoTopUpStatus::Succeeded,
                'stripe_invoice_id' => $invoiceId,
                'failure_reason' => null,
                // A failed row that is paid after all counts in the month of the payment.
                'settled_at' => $row->status === AiAutoTopUpStatus::Succeeded ? $row->settled_at : now(),
            ])->save();
        }));
    }
}
