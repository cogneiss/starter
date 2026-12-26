<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\BillingStanding;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('BillingStandingShared')]
final class BillingStandingData extends Data
{
    public function __construct(public bool $enabled, public BillingStanding $standing) {}
}
