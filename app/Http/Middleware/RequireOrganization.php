<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\MissingOrganizationResponse;
use App\Support\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers with MissingOrganizationResponse when nothing is bound. Apply it to route groups whose data is organization-scoped.
 */
final readonly class RequireOrganization
{
    public function __construct(private OrganizationContext $context) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->context->has()) {
            return resolve(MissingOrganizationResponse::class)->for($request);
        }

        $request->attributes->set(MissingOrganizationResponse::CHECKED, true);

        return $next($request);
    }
}
