<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Resolvers\DomainOrganizationResolver;
use App\Domains\NormalizeDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The "ask" endpoint for on-demand TLS: 200 when the host is a verified custom
 * domain, 404 otherwise. It confirms only what DNS already shows.
 */
final readonly class DomainCheckController
{
    public function __invoke(Request $request, NormalizeDomain $normalize): Response
    {
        $host = $normalize->handle($request->string('domain')->value());

        $verified = $host !== null && DomainOrganizationResolver::verifiedOrganizationId($host) !== null;

        return response()->noContent($verified ? 200 : 404);
    }
}
