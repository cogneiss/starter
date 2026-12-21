<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Enums\AccessRequestStatus;
use Carbon\CarbonInterface;
use Database\Factories\OrganizationAccessRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A verified-email-domain member's ask to join an organization whose domain is
 * set to "request". An approver with members.invite decides it; approval joins
 * through AddOrganizationMember, so seat limits apply.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property string $user_id
 * @property string|null $organization_domain_id
 * @property AccessRequestStatus $status
 * @property string|null $decided_by_id
 * @property CarbonInterface|null $decided_at
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read Organization $organization
 * @property-read User $user
 * @property-read OrganizationDomain|null $domain
 * @property-read User|null $decidedBy
 */
#[Unguarded]
final class OrganizationAccessRequest extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<OrganizationAccessRequestFactory> */
    use HasFactory;

    use HasUuids;

    public function isPending(): bool
    {
        return $this->status === AccessRequestStatus::Pending;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<OrganizationDomain, $this>
     */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(OrganizationDomain::class, 'organization_domain_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'status' => AccessRequestStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
