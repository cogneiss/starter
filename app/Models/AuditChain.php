<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\AuditChainFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The head and prune anchor of one audit hash chain: one per organization and
 * one for the platform (organization_id null). Not scoped to the bound
 * organization: the platform chain has no organization to scope to, and only
 * App\Actions\AppendToAuditChain, audit:prune and audit:verify read it.
 *
 * @property-read string $id
 * @property string $chain_key
 * @property-read ?string $organization_id
 * @property-read string $head_hash
 * @property-read ?int $head_activity_id
 * @property-read string $anchor_hash
 * @property-read ?int $anchor_activity_id
 * @property-read ?CarbonInterface $anchored_at
 * @property-read ?Organization $organization
 */
final class AuditChain extends Model
{
    /** @use HasFactory<AuditChainFactory> */
    use HasFactory;

    use HasUuids;

    public static function keyFor(?string $organizationId): string
    {
        return $organizationId === null ? 'platform' : 'organization:'.$organizationId;
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'organization_id' => 'string',
            'head_activity_id' => 'integer',
            'anchor_activity_id' => 'integer',
            'anchored_at' => 'datetime',
        ];
    }
}
