<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Analytics\Attributes\NoTrack;
use Carbon\CarbonInterface;
use Database\Factories\RevenueSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One day of platform revenue, written by CaptureRevenueSnapshot. It names no
 * organization, so it has no tenant scope and survives a purge. Amounts are
 * micros: a millionth of the currency unit.
 *
 * @property-read string $id
 * @property-read CarbonInterface $captured_on
 * @property-read string $currency
 * @property-read int $mrr_micros
 * @property-read int $new_mrr_micros
 * @property-read int $expansion_mrr_micros
 * @property-read int $contraction_mrr_micros
 * @property-read int $churned_mrr_micros
 * @property-read int $paying_subscriptions
 * @property-read int $new_subscriptions
 * @property-read int $churned_subscriptions
 * @property-read int $trialing_subscriptions
 * @property-read int $unpriced_subscriptions
 */
#[NoTrack]
#[Unguarded]
final class RevenueSnapshot extends Model
{
    /** @use HasFactory<RevenueSnapshotFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['captured_on' => 'date'];
    }
}
