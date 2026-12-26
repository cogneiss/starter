<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Support\OrganizationNetworkPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request from outside the addresses the token was pinned to with a
 * 403. The token's list only narrows: the organization's own policy still
 * applies first.
 */
final readonly class EnforceTokenNetworkPolicy
{
    public function __construct(private OrganizationNetworkPolicy $policy) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof ApiToken && ($token->allowed_ip_ranges ?? []) !== []) {
            abort_unless($this->policy->contains($token->allowed_ip_ranges, $request->ip()), 403, __('This token is not allowed from your network address.'));
        }

        return $next($request);
    }
}
