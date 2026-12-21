<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Enums\DomainJoinMode;
use App\Enums\DomainPurpose;
use Carbon\CarbonInterface;
use Database\Factories\OrganizationDomainFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A DNS name an organization claims, either as an email domain (members join by
 * address) or as a host it serves. Control is proven by a TXT record and
 * rechecked; a claim stays unverified until the record is seen.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property string $domain
 * @property DomainPurpose $purpose
 * @property string $verification_token
 * @property CarbonInterface|null $verified_at
 * @property CarbonInterface|null $last_checked_at
 * @property int $failed_checks
 * @property DomainJoinMode|null $join_mode
 * @property string|null $join_role
 * @property-read string|null $created_by_id
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read Organization $organization
 * @property-read User|null $createdBy
 */
#[Unguarded]
final class OrganizationDomain extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<OrganizationDomainFactory> */
    use HasFactory;

    use HasUuids;

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * The name a TXT record is published under.
     */
    public function recordName(): string
    {
        return config()->string('domains.txt_prefix').'.'.$this->domain;
    }

    /**
     * The value that record must carry.
     */
    public function recordValue(): string
    {
        return 'starter-verify='.$this->verification_token;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'purpose' => DomainPurpose::class,
            'join_mode' => DomainJoinMode::class,
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'failed_checks' => 'integer',
        ];
    }
}
