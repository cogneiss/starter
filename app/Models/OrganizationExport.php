<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Enums\OrganizationExportStatus;
use Carbon\CarbonInterface;
use Database\Factories\OrganizationExportFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One request to download everything an organization owns, and the zip it
 * produced. The file goes when the row expires or the organization goes.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property-read string|null $requested_by_id
 * @property OrganizationExportStatus $status
 * @property string $disk
 * @property string|null $path
 * @property int|null $size_bytes
 * @property string|null $checksum_sha256
 * @property string|null $failure_reason
 * @property CarbonInterface|null $completed_at
 * @property CarbonInterface|null $expires_at
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read Organization $organization
 * @property-read User|null $requestedBy
 */
#[Unguarded]
final class OrganizationExport extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<OrganizationExportFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * Deletes the file and marks the row expired, so a lapsed export is never
     * downloadable whether or not the prune command has run yet.
     */
    public function expire(): void
    {
        if ($this->path !== null) {
            Storage::disk($this->disk)->delete($this->path);
        }

        $this->forceFill(['status' => OrganizationExportStatus::Expired, 'path' => null])->save();
    }

    public function hasLapsed(): bool
    {
        return $this->status === OrganizationExportStatus::Expired
            || ($this->expires_at !== null && $this->expires_at->isPast());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'status' => OrganizationExportStatus::class,
            'size_bytes' => 'integer',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
