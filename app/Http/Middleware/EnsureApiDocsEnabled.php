<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes the generated API docs a 404 while `API_DOCS_ENABLED` is off. Read per
 * request, so the routes exist either way and a cached route file stays right.
 */
final readonly class EnsureApiDocsEnabled
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config()->boolean('api.docs_enabled'), 404);

        return $next($request);
    }
}
