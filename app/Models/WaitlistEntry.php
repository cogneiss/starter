<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LowercasesEmail;
use App\Enums\WaitlistStatus;
use Carbon\CarbonInterface;
use Database\Factories\WaitlistEntryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person waiting to register. No organization owns it, so it carries no
 * organization scope; the platform admin decides it.
 *
 * @property-read string $id
 * @property-read string $email
 * @property-read string|null $name
 * @property-read WaitlistStatus $status
 * @property-read string|null $decided_by_id
 * @property-read CarbonInterface|null $decided_at
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read User|null $decidedBy
 */
final class WaitlistEntry extends Model
{
    /** @use HasFactory<WaitlistEntryFactory> */
    use HasFactory;

    use HasUuids;
    use LowercasesEmail;

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'status' => WaitlistStatus::class,
            'decided_by_id' => 'string',
            'decided_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
