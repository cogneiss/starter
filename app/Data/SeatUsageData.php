<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('SeatUsage')]
final class SeatUsageData extends Data
{
    public function __construct(
        public int $used,
        public int $limit,
    ) {}
}
