<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Support\Analytics\Attributes\NoTrack;
use Carbon\CarbonInterface;
use Database\Factories\UsageReportFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One frozen window of metered usage for an organization. The id is the event
 * identifier Stripe dedupes on, so a retry sends the same id and quantity.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property-read string $meter
 * @property-read CarbonInterface $window_start
 * @property-read CarbonInterface $window_end
 * @property-read int $quantity
 * @property CarbonInterface|null $attempted_at
 * @property CarbonInterface|null $reported_at
 * @property CarbonInterface|null $abandoned_at
 */
#[NoTrack]
final class UsageReport extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<UsageReportFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'organization_id' => 'string',
            'window_start' => 'datetime',
            'window_end' => 'datetime',
            'quantity' => 'integer',
            'attempted_at' => 'datetime',
            'reported_at' => 'datetime',
            'abandoned_at' => 'datetime',
        ];
    }
}
