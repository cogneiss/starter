<?php

declare(strict_types=1);

use App\Models\ApiIdempotencyKey;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

it('deletes expired keys in every organization and keeps live ones', function (): void {
    ApiIdempotencyKey::factory()->expired()->count(2)->create();
    $live = ApiIdempotencyKey::factory()->create();

    $this->artisan('api:prune-idempotency-keys')->assertSuccessful();

    expect(ApiIdempotencyKey::withoutOrganizationScope()->pluck('id')->all())->toBe([$live->id]);
});

it('belongs to the token that sent it', function (): void {
    $key = ApiIdempotencyKey::factory()->create();

    expect($key->token())->toBeInstanceOf(BelongsTo::class)
        ->and($key->token()->getForeignKeyName())->toBe('token_id');
});
