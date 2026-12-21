<?php

declare(strict_types=1);

use App\Http\Middleware\EnforceIdempotencyKey;
use App\Http\Middleware\EnsureTokenMatchesOrganization;
use App\Models\ApiIdempotencyKey;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Support\Facades\Route;

/**
 * The middleware is exercised on test-only routes; the write API wires it later.
 */
beforeEach(function (): void {
    $this->runs = 0;
    $runs = &$this->runs;

    Route::middleware(['auth:sanctum', EnsureTokenMatchesOrganization::class, EnforceIdempotencyKey::class])
        ->group(function () use (&$runs): void {
            Route::post('/api/v1/_idem', function () use (&$runs) {
                $runs++;

                return response()->json(['run' => $runs], 201);
            });
            Route::patch('/api/v1/_idem', function () use (&$runs) {
                $runs++;

                return response()->json(['run' => $runs]);
            });
            Route::post('/api/v1/_idem-fail', function () use (&$runs) {
                $runs++;

                return response()->json(['message' => 'boom'], 500);
            });
            Route::post('/api/v1/_idem-other', fn () => response()->json([]));
        });

    Route::middleware(['auth:sanctum', EnsureTokenMatchesOrganization::class, EnforceIdempotencyKey::class])
        ->get('/_idem-read', fn () => response()->json(['ok' => true]));

    $this->organization = Organization::factory()->create();
    $this->member = User::factory()->forOrganization($this->organization)->create();
    [$this->token, $this->bearer] = apiBearer($this->organization, user: $this->member);
});

function idem(string $bearer, string $key, array $body = ['a' => 1], string $uri = '/api/v1/_idem', string $method = 'postJson')
{
    // Sanctum's guard caches the user it resolved, so a second bearer needs a fresh guard.
    resolve(Factory::class)->forgetGuards();

    return test()->withHeaders(['Authorization' => $bearer, 'Idempotency-Key' => $key])->{$method}($uri, $body);
}

it('runs the first request and stores the response', function (): void {
    idem($this->bearer, 'k1')->assertCreated()->assertJson(['run' => 1])->assertHeaderMissing('Idempotency-Replayed');

    $row = ApiIdempotencyKey::query()->firstOrFail();

    expect($row->response_status)->toBe(201)
        ->and($row->token_id)->toBe($this->token->id)
        ->and($row->organization_id)->toBe($this->organization->id);
});

it('replays an identical request without running it again', function (): void {
    idem($this->bearer, 'k1')->assertCreated();

    idem($this->bearer, 'k1', ['a' => 1])
        ->assertCreated()
        ->assertHeader('Idempotency-Replayed', 'true')
        ->assertJson(['run' => 1]);

    expect($this->runs)->toBe(1);
});

it('treats body key order as the same request', function (): void {
    idem($this->bearer, 'k1', ['a' => 1, 'b' => ['y' => 1, 'x' => 2]])->assertCreated();

    idem($this->bearer, 'k1', ['b' => ['x' => 2, 'y' => 1], 'a' => 1])->assertHeader('Idempotency-Replayed', 'true');

    expect($this->runs)->toBe(1);
});

it('refuses the same key with a different body or path', function (): void {
    idem($this->bearer, 'k1')->assertCreated();

    idem($this->bearer, 'k1', ['a' => 2])->assertUnprocessable();
    idem($this->bearer, 'k1', ['a' => 1], '/api/v1/_idem-other')->assertUnprocessable();

    expect($this->runs)->toBe(1);
});

it('answers 409 while the first request is in flight', function (): void {
    $hash = null;
    idem($this->bearer, 'k1')->assertCreated();
    ApiIdempotencyKey::query()->update(['response_status' => null, 'response_body' => null]);

    idem($this->bearer, 'k1')->assertStatus(409);
});

it('lets a key be claimed again once its unanswered row is older than the lease', function (): void {
    idem($this->bearer, 'k1')->assertCreated();
    ApiIdempotencyKey::query()->update([
        'response_status' => null,
        'response_body' => null,
        'created_at' => now()->subMinutes(config()->integer('api.idempotency_lease_minutes') + 1),
    ]);

    idem($this->bearer, 'k1')->assertCreated();

    expect($this->runs)->toBe(2);
});

it('does not store a 5xx and lets the client retry', function (): void {
    idem($this->bearer, 'k1', uri: '/api/v1/_idem-fail')->assertStatus(500);

    expect(ApiIdempotencyKey::query()->count())->toBe(0);

    idem($this->bearer, 'k1', uri: '/api/v1/_idem-fail')->assertStatus(500);

    expect($this->runs)->toBe(2);
});

it('requires the header on POST when configured', function (): void {
    $this->withHeader('Authorization', $this->bearer)->postJson('/api/v1/_idem', ['a' => 1])->assertStatus(400);

    config()->set('api.idempotency_required', false);

    $this->withHeader('Authorization', $this->bearer)->postJson('/api/v1/_idem', ['a' => 1])->assertCreated();
});

it('rejects an empty or oversized key', function (): void {
    idem($this->bearer, '')->assertStatus(400);
    idem($this->bearer, str_repeat('k', 256))->assertStatus(400);
});

it('does not require the header on PATCH but honours one', function (): void {
    $this->withHeader('Authorization', $this->bearer)->patchJson('/api/v1/_idem', ['a' => 1])->assertOk();

    idem($this->bearer, 'p1', method: 'patchJson')->assertOk();
    idem($this->bearer, 'p1', method: 'patchJson')->assertHeader('Idempotency-Replayed', 'true');
});

it('leaves reads alone', function (): void {
    $this->withHeader('Authorization', $this->bearer)->getJson('/_idem-read')->assertOk();

    expect(ApiIdempotencyKey::query()->count())->toBe(0);
});

it('keeps keys per token', function (): void {
    [, $other] = apiBearer($this->organization, user: $this->member);

    idem($this->bearer, 'shared')->assertJson(['run' => 1]);
    idem($other, 'shared')->assertJson(['run' => 2])->assertHeaderMissing('Idempotency-Replayed');

    expect(ApiIdempotencyKey::query()->count())->toBe(2);
});

it('runs again once a stored key has expired', function (): void {
    idem($this->bearer, 'k1')->assertJson(['run' => 1]);
    ApiIdempotencyKey::query()->update(['expires_at' => now()->subMinute()]);

    idem($this->bearer, 'k1')->assertJson(['run' => 2])->assertHeaderMissing('Idempotency-Replayed');
});

it('passes through when the request has no api token', function (): void {
    $this->postJson('/api/v1/_idem', [])->assertUnauthorized();
});
