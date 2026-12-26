<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LegalDocument;
use Carbon\CarbonInterface;
use Database\Factories\LegalAcceptanceFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's acceptance of one version of one legal document. A row is never
 * edited, and it holds no name, address, IP or user agent.
 *
 * @property-read string $id
 * @property-read string $user_id
 * @property-read LegalDocument $document
 * @property-read string $version
 * @property-read CarbonInterface $accepted_at
 * @property-read User $user
 */
#[WithoutTimestamps]
final class LegalAcceptance extends Model
{
    /** @use HasFactory<LegalAcceptanceFactory> */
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
            'user_id' => 'string',
            'document' => LegalDocument::class,
            'accepted_at' => 'datetime',
        ];
    }
}
