<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Support\Analytics\Attributes\NoTrack;
use Carbon\CarbonInterface;
use Database\Factories\ApiIdempotencyKeyFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The stored outcome of one write request, keyed by the Idempotency-Key a
 * token sent. A null response_status means the first request is in flight.
 *
 * @property-read string $id
 * @property-read string $organization_id
 * @property-read string $token_id
 * @property-read string $key
 * @property-read string $request_hash
 * @property-read int|null $response_status
 * @property-read array<string, mixed>|null $response_body
 * @property-read CarbonInterface $expires_at
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read Organization $organization
 * @property-read ApiToken $token
 */
#[NoTrack]
final class ApiIdempotencyKey extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ApiIdempotencyKeyFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return BelongsTo<ApiToken, $this>
     */
    public function token(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'token_id');
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'organization_id' => 'string',
            'token_id' => 'string',
            'response_status' => 'integer',
            'response_body' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
