<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Enums\AiReservationStatus;
use Carbon\CarbonInterface;
use Database\Factories\AiCreditReservationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The estimate an AI run holds against the organization's monthly budget until
 * its real cost is charged. Not money: the ledger records real charges only.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property-read string|null $user_id
 * @property-read string $run_id
 * @property-read int $amount_micros
 * @property-read AiReservationStatus $status
 * @property-read CarbonInterface $expires_at
 * @property-read CarbonInterface|null $settled_at
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read Organization $organization
 * @property-read User|null $user
 */
final class AiCreditReservation extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<AiCreditReservationFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
            'amount_micros' => 'integer',
            'status' => AiReservationStatus::class,
            'expires_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }
}
