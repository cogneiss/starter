<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Enums\AiAutoTopUpStatus;
use App\Enums\AiAutoTopUpStop;
use App\Support\Analytics\Attributes\NoTrack;
use Carbon\CarbonInterface;
use Database\Factories\AiAutoTopUpFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One attempt to buy a credit pack by itself. The id is the base of every
 * Stripe idempotency key, and the credit is frozen when the attempt is made.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property string $pack
 * @property int $credit_micros
 * @property AiAutoTopUpStatus $status
 * @property string|null $stripe_invoice_id
 * @property AiAutoTopUpStop|null $failure_reason
 * @property CarbonInterface|null $attempted_at
 * @property CarbonInterface|null $settled_at
 */
#[NoTrack]
final class AiAutoTopUp extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<AiAutoTopUpFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * How many attempts of the bound organization count toward the calendar
     * month (UTC): first sent, settled or, while unsent, made in it. An attempt
     * sent in one month and paid in the next counts in both, so neither month
     * can go over its limit.
     */
    public static function usedThisMonth(?CarbonInterface $now = null): int
    {
        $start = ($now ?? now())->copy()->utc()->startOfMonth();

        return self::query()
            ->where(fn (Builder $query): Builder => $query->where('attempted_at', '>=', $start)
                ->orWhere('settled_at', '>=', $start)
                ->orWhere(fn (Builder $unsent): Builder => $unsent->whereNull('attempted_at')->where('created_at', '>=', $start)))
            ->count();
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'organization_id' => 'string',
            'credit_micros' => 'integer',
            'status' => AiAutoTopUpStatus::class,
            'failure_reason' => AiAutoTopUpStop::class,
            'attempted_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }
}
