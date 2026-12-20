<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ImpersonationLog;
use App\Models\SupportAccessGrant;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A support access grant as the settings page shows it, with the staff visits
 * made under it.
 */
#[TypeScript('SupportAccessGrant')]
final class SupportAccessGrantData extends Data
{
    /**
     * @param  list<SupportAccessUseData>  $uses
     */
    public function __construct(
        public string $id,
        public ?string $note,
        public ?string $grantedByName,
        public string $expiresAt,
        public ?string $revokedAt,
        public bool $active,
        public string $createdAt,
        public array $uses,
    ) {}

    public static function fromModel(SupportAccessGrant $grant): self
    {
        return new self(
            id: $grant->id,
            note: $grant->note,
            grantedByName: $grant->grantedBy?->name,
            expiresAt: $grant->expires_at->toIso8601String(),
            revokedAt: $grant->revoked_at?->toIso8601String(),
            active: $grant->isActive(),
            createdAt: $grant->created_at->toIso8601String(),
            uses: array_values($grant->impersonationLogs
                ->map(fn (ImpersonationLog $log): SupportAccessUseData => SupportAccessUseData::fromModel($log))
                ->all()),
        );
    }
}
