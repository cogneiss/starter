<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a browser request to the MCP endpoint from any origin but the
 * application's own, as the MCP HTTP transport asks, so a page on another site
 * cannot drive a token-holder's client through DNS rebinding. A request with no
 * Origin header is not from a browser and passes. Unlike the package's own
 * check, localhost origins get no exemption.
 */
final readonly class ValidateMcpOrigin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');

        abort_if($origin !== null && $this->normalize($origin) !== $this->normalize(config()->string('app.url')), 403, 'The request origin is not allowed.');

        return $next($request);
    }

    private function normalize(string $url): ?string
    {
        $parts = parse_url(mb_strtolower(mb_trim($url)));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);

        return $parts['scheme'].'://'.$parts['host'].':'.$port;
    }
}
