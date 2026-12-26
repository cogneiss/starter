<?php

declare(strict_types=1);

use App\Http\Middleware\ApplyRateTier;
use App\Http\Middleware\EnforceOrganizationNetworkPolicy;
use App\Http\Middleware\EnforceTokenNetworkPolicy;
use App\Http\Middleware\EnsureTokenMatchesOrganization;
use App\Http\Middleware\LogApiRequest;
use App\Http\Middleware\ThrottleFailedApiAuthentication;
use App\Http\Middleware\ValidateMcpOrigin;
use App\Mcp\Servers\StarterAiServer;
use App\Support\ApiAbilities;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

/*
|--------------------------------------------------------------------------
| MCP Servers
|--------------------------------------------------------------------------
|
| The stdio server is started by a client on the developer's own machine, as
| themselves, and its .mcp.json entry ships disabled: no MCP server is always
| on. The remote endpoint at POST /mcp ships off behind AI_MCP_REMOTE; with it
| off the route does not exist. When on it runs the /api/v1 token pipeline: a
| bearer token pinned to one organization, the mcp:use ability, the
| organization's network policy, request logging and the plan's rate tier.
| See wiki/domains/ai-mcp-server.md.
|
*/

Mcp::local('starter-ai', StarterAiServer::class);

if (config('ai.mcp.remote_enabled') === true) {
    Mcp::web('/mcp', StarterAiServer::class)->middleware([
        ValidateMcpOrigin::class,
        ThrottleFailedApiAuthentication::class,
        'auth:sanctum',
        EnsureTokenMatchesOrganization::class,
        CheckAbilities::class.':'.ApiAbilities::MCP_USE,
        LogApiRequest::class,
        EnforceOrganizationNetworkPolicy::class,
        EnforceTokenNetworkPolicy::class,
        ApplyRateTier::class,
    ]);
}
