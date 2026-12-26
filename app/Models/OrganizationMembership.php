<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MembershipStatus;
use Carbon\CarbonInterface;
use Database\Factories\OrganizationMembershipFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property-read string $id
 * @property-read string $organization_id
 * @property-read string $user_id
 * @property-read MembershipStatus $status
 * @property-read CarbonInterface|null $joined_at
 * @property-read CarbonInterface|null $two_factor_grace_ends_at
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read Organization $organization
 * @property-read User $user
 */
final class OrganizationMembership extends Model implements HasMedia
{
    /** @use HasFactory<OrganizationMembershipFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMedia;

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The package would clear media through the organization-scoped relation,
     * which needs a bound organization the deleting caller may not have.
     * Media is deleted by purgeMedia() instead, by this membership's own key.
     */
    public function shouldDeletePreservingMedia(): bool
    {
        return true;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')->singleFile();
    }

    public function avatarUrl(): ?string
    {
        $avatar = $this->getFirstMedia('avatar');

        return $avatar instanceof Media ? $avatar->displayUrl() : null;
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'organization_id' => 'string',
            'user_id' => 'string',
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
            'two_factor_grace_ends_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Run when the membership is deleting (AppServiceProvider).
     */
    public function purgeMedia(): void
    {
        // Cross-organization on purpose: the rows are named by this
        // membership's own key, so no other organization's media is reached.
        Media::withoutOrganizationScope()
            ->where('model_type', $this->getMorphClass())
            ->where('model_id', $this->getKey())
            ->each(fn (Media $media): ?bool => $media->delete());
    }
}
