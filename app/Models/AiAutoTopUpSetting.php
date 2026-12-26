<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Enums\AiAutoTopUpStop;
use App\Support\Analytics\Attributes\NoTrack;
use Carbon\CarbonInterface;
use Database\Factories\AiAutoTopUpSettingFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An organization's choice to buy an AI credit pack by itself when its balance
 * runs low, with who agreed to it, when, and under which terms.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property bool $enabled
 * @property string $pack
 * @property int $threshold_micros
 * @property int $monthly_limit
 * @property string|null $consented_by_id
 * @property CarbonInterface|null $consented_at
 * @property string|null $terms_version
 * @property AiAutoTopUpStop|null $disabled_reason
 * @property-read CarbonInterface|null $updated_at
 * @property-read Organization|null $organization
 */
#[NoTrack]
final class AiAutoTopUpSetting extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<AiAutoTopUpSettingFactory> */
    use HasFactory;

    use HasUuids;

    public const int NOTICE_DAYS = 7;

    /**
     * The cache name that marks this stop as told to the owners, or null when
     * there is nothing to tell: the setting is on, a person turned it off, or
     * the stop is too old to still be news.
     */
    public function stopNotice(): ?string
    {
        return ! $this->enabled && $this->disabled_reason !== null && $this->updated_at instanceof CarbonInterface
            && $this->updated_at->gt(now()->subDays(self::NOTICE_DAYS))
            ? "auto-top-up-stopped:{$this->updated_at->getTimestamp()}"
            : null;
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'organization_id' => 'string',
            'enabled' => 'boolean',
            'threshold_micros' => 'integer',
            'monthly_limit' => 'integer',
            'consented_by_id' => 'string',
            'consented_at' => 'datetime',
            'disabled_reason' => AiAutoTopUpStop::class,
        ];
    }
}
