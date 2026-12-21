<?php

declare(strict_types=1);

namespace App\Data;

use App\Billing\CreditPack;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An AI credit pack the organization can buy. The Stripe price id stays on
 * the server.
 */
#[TypeScript('BillingCreditPack')]
final class BillingCreditPackData extends Data
{
    public function __construct(
        public string $key,
        public string $name,
        public int $creditMicros,
    ) {}

    public static function fromPack(CreditPack $pack): self
    {
        return new self($pack->key, $pack->name, $pack->creditMicros);
    }
}
