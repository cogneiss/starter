<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Slows down token guessing. Each 401 counts against the caller's address, and
 * over the limit every request from it is a 429 before the token is looked up.
 *
 * Known limit: a valid token behind the same address waits too. The upgrade
 * path is a per-token-prefix key, which would need part of the token in the
 * limiter key; the key holds the address only.
 */
final readonly class ThrottleFailedApiAuthentication
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = 'api:failed-auth:'.($request->ip() ?? 'unknown');
        $limit = config()->integer('api.failed_auth_per_minute');

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return new JsonResponse(['message' => 'Too many requests.'], 429, [
                'Retry-After' => (string) RateLimiter::availableIn($key),
            ]);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 401) {
            RateLimiter::increment($key, 60);
        }

        return $response;
    }
}
