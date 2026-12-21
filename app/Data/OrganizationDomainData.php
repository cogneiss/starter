<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\DomainJoinMode;
use App\Enums\DomainPurpose;
use App\Models\OrganizationDomain;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A claimed name as the settings list shows it, with the TXT record to publish
 * while it is unverified. The token is published in DNS by design, so showing
 * it to a domain manager reveals nothing.
 */
#[TypeScript('OrganizationDomain')]
final class OrganizationDomainData extends Data
{
    public function __construct(
        public string $id,
        public string $domain,
        public DomainPurpose $purpose,
        public bool $verified,
        public ?string $verifiedAt,
        public ?string $lastCheckedAt,
        public string $recordName,
        public string $recordValue,
        public ?string $cnameTarget,
        public ?DomainJoinMode $joinMode,
        public ?string $joinRole,
        public string $createdAt,
    ) {}

    public static function fromModel(OrganizationDomain $domain): self
    {
        return new self(
            id: $domain->id,
            domain: $domain->domain,
            purpose: $domain->purpose,
            verified: $domain->isVerified(),
            verifiedAt: $domain->verified_at?->toIso8601String(),
            lastCheckedAt: $domain->last_checked_at?->toIso8601String(),
            recordName: $domain->recordName(),
            recordValue: $domain->recordValue(),
            cnameTarget: $domain->purpose === DomainPurpose::Host ? self::appHost() : null,
            joinMode: $domain->join_mode,
            joinRole: $domain->join_role,
            createdAt: $domain->created_at->toIso8601String(),
        );
    }

    private static function appHost(): ?string
    {
        $host = parse_url(config()->string('app.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }
}
