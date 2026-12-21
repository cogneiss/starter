<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ApiIdempotencyKey;
use App\Models\ApiToken;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes an API write safe to retry. POST, PATCH and DELETE carry an
 * Idempotency-Key header; the first request with a key runs and its response is
 * stored, an identical retry gets that response back with
 * `Idempotency-Replayed: true`. The unique index on (organization, token, key)
 * is the lock, so two simultaneous identical requests cannot both run.
 *
 * A row with no response after `api.idempotency_lease_minutes` belongs to a
 * request that died, so the key is released instead of locked until it expires.
 *
 * Keys belong to a token. The header value is never logged.
 */
final readonly class EnforceIdempotencyKey
{
    private const string HEADER = 'Idempotency-Key';

    private const int MAX_KEY_LENGTH = 255;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! in_array($request->method(), ['POST', 'PATCH', 'DELETE'], true) || ! $token instanceof ApiToken) {
            return $next($request);
        }

        $key = $request->header(self::HEADER);

        if (! is_string($key) || $key === '' || mb_strlen($key) > self::MAX_KEY_LENGTH) {
            // A PATCH or DELETE is retry-safe by itself unless a key was sent, so only POST must carry one.
            if ($key === null && ($request->method() !== 'POST' || ! config()->boolean('api.idempotency_required'))) {
                return $next($request);
            }

            return $this->error(400, 'A valid Idempotency-Key header (1 to 255 characters) is required.');
        }

        $hash = $this->requestHash($request);
        $scope = ['organization_id' => $token->organization_id, 'token_id' => $token->id, 'key' => $key];

        // An expired row, or one still unanswered after the lease (its worker died), is cleared so the key can be claimed again.
        ApiIdempotencyKey::query()->where($scope)
            ->where(fn (Builder $query) => $query->where('expires_at', '<=', now())
                ->orWhere(fn (Builder $inFlight) => $inFlight->whereNull('response_status')
                    ->where('created_at', '<=', now()->subMinutes(config()->integer('api.idempotency_lease_minutes')))))
            ->toBase()->delete();

        $claimed = ApiIdempotencyKey::query()->toBase()->insertOrIgnore([
            'id' => (string) Str::uuid(),
            ...$scope,
            'request_hash' => $hash,
            'expires_at' => now()->addHours(config()->integer('api.idempotency_hours')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($claimed === 0) {
            return $this->replay(ApiIdempotencyKey::query()->where($scope)->firstOrFail(), $hash);
        }

        $response = $next($request);

        if ($response->getStatusCode() >= 500) {
            // A server failure is not an answer to remember: the client may retry.
            ApiIdempotencyKey::query()->where($scope)->toBase()->delete();

            return $response;
        }

        ApiIdempotencyKey::query()->where($scope)->toBase()->update([
            'response_status' => $response->getStatusCode(),
            'response_body' => json_encode(['content' => (string) $response->getContent()], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        return $response;
    }

    private function replay(ApiIdempotencyKey $stored, string $hash): Response
    {
        if (! hash_equals($stored->request_hash, $hash)) {
            return $this->error(422, 'This Idempotency-Key was already used with a different request.');
        }

        if ($stored->response_status === null) {
            return $this->error(409, 'A request with this Idempotency-Key is still being processed.');
        }

        return new HttpResponse(Arr::string($stored->response_body ?? [], 'content'), $stored->response_status, [
            'Content-Type' => 'application/json',
            'Idempotency-Replayed' => 'true',
        ]);
    }

    private function requestHash(Request $request): string
    {
        // The hash is a fingerprint, not a write: it reads the parsed body and query without feeding any model.
        $body = [
            'query' => $request->query->all(),
            'form' => $request->request->all(),
            'json' => $request->json()->all(),
        ];
        $this->sortKeys($body);

        return hash('sha256', $request->method()."\n".$request->path()."\n".json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<mixed>  $value
     */
    private function sortKeys(array &$value): void
    {
        ksort($value);

        foreach ($value as &$item) {
            if (is_array($item)) {
                $this->sortKeys($item);
            }
        }
    }

    private function error(int $status, string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status);
    }
}
