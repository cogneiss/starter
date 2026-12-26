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
        $key = 'api:failed-auth:'.$this->caller($request);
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

    /**
     * The caller's address; an IPv6 one is reduced to its /64, the smallest
     * block a single subscriber controls, so rotating inside it does not help.
     */
    private function caller(Request $request): string
    {
        $ip = $request->ip() ?? 'unknown';
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }

        return mb_substr(bin2hex((string) inet_pton($ip)), 0, 16).'::/64';
    }
}
