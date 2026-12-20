<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Support\RowSecurity;
use Carbon\CarbonInterface;
use Database\Factories\SupportAccessGrantFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An organization's permission for platform staff to impersonate its members,
 * for a limited time. Any platform staff member may use an active grant.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property-read string|null $granted_by_id
 * @property-read string|null $note
 * @property-read CarbonInterface $expires_at
 * @property-read CarbonInterface|null $revoked_at
 * @property-read string|null $revoked_by_id
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read User|null $grantedBy
 * @property-read User|null $revokedBy
 */
#[Unguarded]
final class SupportAccessGrant extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<SupportAccessGrantFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * Not revoked and not expired: the only grants staff can use.
     *
     * @return Builder<self>
     */
    public static function active(): Builder
    {
        return self::query()
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    /**
     * The active grant of one organization, looked up across the scope because
     * platform staff have no organization bound when they start.
     */
    public static function activeFor(?string $organizationId): ?self
    {
        if ($organizationId === null) {
            return null;
        }

        return RowSecurity::bypass(fn (): ?self => self::withoutOrganizationScope()
            ->where('organization_id', $organizationId)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->latest('expires_at')
            ->first());
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_id');
    }

    /**
     * @return HasMany<ImpersonationLog, $this>
     */
    public function impersonationLogs(): HasMany
    {
        return $this->hasMany(ImpersonationLog::class);
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'organization_id' => 'string',
            'granted_by_id' => 'string',
            'revoked_by_id' => 'string',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
