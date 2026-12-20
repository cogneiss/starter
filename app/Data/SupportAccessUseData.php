<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ImpersonationLog;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One time platform staff used a grant, as the organization's members see it.
 */
#[TypeScript('SupportAccessUse')]
final class SupportAccessUseData extends Data
{
    public function __construct(
        public string $staffName,
        public string $startedAt,
        public ?string $endedAt,
    ) {}

    public static function fromModel(ImpersonationLog $log): self
    {
        return new self(
            staffName: $log->impersonator->name,
            startedAt: $log->started_at->toIso8601String(),
            endedAt: $log->ended_at?->toIso8601String(),
        );
    }
}
