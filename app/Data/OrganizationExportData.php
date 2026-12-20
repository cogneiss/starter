<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\OrganizationExportStatus;
use App\Models\OrganizationExport;
use Illuminate\Support\Facades\URL;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An export as the settings list shows it. The storage path never appears; a
 * ready export carries a signed link that lapses after 30 minutes.
 */
#[TypeScript('OrganizationExport')]
final class OrganizationExportData extends Data
{
    public function __construct(
        public string $id,
        public OrganizationExportStatus $status,
        public ?int $sizeBytes,
        public ?string $checksumSha256,
        public ?string $failureReason,
        public ?string $requestedBy,
        public string $createdAt,
        public ?string $completedAt,
        public ?string $expiresAt,
        public ?string $downloadUrl,
    ) {}

    public static function fromModel(OrganizationExport $export): self
    {
        $downloadable = $export->status === OrganizationExportStatus::Ready && ! $export->hasLapsed();

        return new self(
            id: $export->id,
            status: $export->status,
            sizeBytes: $export->size_bytes,
            checksumSha256: $export->checksum_sha256,
            failureReason: $export->failure_reason,
            requestedBy: $export->requestedBy?->name,
            createdAt: $export->created_at->toIso8601String(),
            completedAt: $export->completed_at?->toIso8601String(),
            expiresAt: $export->expires_at?->toIso8601String(),
            downloadUrl: $downloadable
                ? URL::temporarySignedRoute('organization-export.download', now()->addMinutes(30), ['export' => $export->id])
                : null,
        );
    }
}
