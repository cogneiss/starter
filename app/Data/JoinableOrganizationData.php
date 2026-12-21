<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\DomainJoinMode;
use App\Models\OrganizationDomain;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An organization a person may join by email domain. Name and logo only: no
 * member counts, so discovery says nothing about how big the team is.
 */
#[TypeScript('JoinableOrganization')]
final class JoinableOrganizationData extends Data
{
    public function __construct(
        public string $domainId,
        public string $name,
        public ?string $logoUrl,
        public DomainJoinMode $joinMode,
        public ?string $pendingRequestId,
    ) {}

    public static function fromModel(OrganizationDomain $domain, ?string $pendingRequestId): self
    {
        assert($domain->join_mode instanceof DomainJoinMode);

        return new self(
            domainId: $domain->id,
            name: $domain->organization->name,
            logoUrl: $domain->organization->logoUrl(),
            joinMode: $domain->join_mode,
            pendingRequestId: $pendingRequestId,
        );
    }
}
