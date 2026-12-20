<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Organization;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('ArchivedOrganization')]
final class ArchivedOrganizationData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $archived_at,
        public string $restorable_until,
    ) {}

    public static function fromModel(Organization $organization, int $retentionDays): self
    {
        $archivedAt = $organization->deleted_at;
        assert($archivedAt !== null);

        return new self(
            id: $organization->id,
            name: $organization->name,
            archived_at: $archivedAt->toIso8601String(),
            restorable_until: $archivedAt->copy()->addDays($retentionDays)->toIso8601String(),
        );
    }
}
