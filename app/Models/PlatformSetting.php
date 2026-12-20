<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlatformSettingKey;
use Carbon\CarbonInterface;
use Database\Factories\PlatformSettingFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One platform-wide setting. No organization owns it, so it carries no
 * organization scope. Read it through `App\Support\PlatformSettings`, which
 * caches the value and falls back to the config default.
 *
 * @property-read string $id
 * @property-read PlatformSettingKey $key
 * @property-read bool|int|string|null $value
 * @property-read string|null $updated_by_id
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read User|null $updatedBy
 */
final class PlatformSetting extends Model
{
    /** @use HasFactory<PlatformSettingFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'key' => PlatformSettingKey::class,
            'value' => 'json',
            'updated_by_id' => 'string',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
