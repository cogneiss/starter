<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * @property-read string $id
 * @property-read string $name
 * @property-read string $slug
 * @property-read bool $require_two_factor
 * @property-read bool $personal
 * @property-read string|null $brand_primary_color
 * @property-read string|null $brand_accent_color
 * @property-read list<array{cidr: string, label: string|null}>|null $allowed_ip_ranges
 * @property-read int|null $idle_timeout_minutes
 * @property string|null $logo_path
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read CarbonInterface|null $deleted_at
 * @property-read Collection<int, OrganizationMembership> $memberships
 * @property-read Collection<int, User> $users
 * @property-read Collection<int, OrganizationDomain> $domains
 */
final class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    use HasUuids;
    use SoftDeletes;

    /**
     * @return HasMany<OrganizationDomain, $this>
     */
    public function domains(): HasMany
    {
        return $this->hasMany(OrganizationDomain::class);
    }

    /**
     * @return HasMany<OrganizationMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMembership::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_memberships')
            ->withPivot(['status', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * The public address of the logo, or null while the organization has none.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : Storage::disk('public')->url($this->logo_path);
    }

    public function cacheKey(string $name): string
    {
        return "org:{$this->id}:{$name}";
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'name' => 'string',
            'slug' => 'string',
            'require_two_factor' => 'boolean',
            'personal' => 'boolean',
            'brand_primary_color' => 'string',
            'brand_accent_color' => 'string',
            'allowed_ip_ranges' => 'array',
            'idle_timeout_minutes' => 'integer',
            'logo_path' => 'string',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
