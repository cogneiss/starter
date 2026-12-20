<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Ai\Tools\Concerns\AuthorizesToolCall;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\User;
use App\Resources\ResourceRegistry;
use App\Support\AiAvailability;
use App\Support\OrganizationContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Lang;
use Laravel\Mcp\Request;

/**
 * Who is calling, and which organization they are calling in.
 *
 * Every MCP primitive starts here, so a client with no identity is refused the
 * same way whether it called a tool, read a resource or asked for a prompt.
 */
trait ResolvesMember
{
    use AuthorizesToolCall;

    /**
     * @return list{User, Organization}
     *
     * @throws AuthenticationException|AuthorizationException
     */
    protected function member(Request $request): array
    {
        throw_if(AiAvailability::killed(), AuthorizationException::class, Lang::string('ui.ai_budget.platform_disabled'));

        $user = $request->user();

        throw_unless($user instanceof User, AuthenticationException::class, 'This server answers a signed-in member only. Over stdio, set STARTER_MCP_USER to the email of your account.');

        $pinned = resolve(OrganizationContext::class)->get();

        if ($pinned instanceof Organization) {
            throw_unless($user->belongsToOrganization($pinned), AuthorizationException::class, "This member has no active membership in the token's organization.");

            return [$user, $pinned];
        }

        $organization = $user->currentOrganization;

        throw_unless($organization instanceof Organization, AuthorizationException::class, 'This member has no current organization to work in.');

        return [$user, $organization];
    }

    /**
     * The resource keys this caller may read. Over stdio, and for a caller with
     * no API token, that is every registered resource; a token holds only the
     * `read:<key>` abilities it was created with, so any other key does not
     * exist as far as it can tell.
     *
     * @return list<string>
     */
    protected function readableKeys(mixed $user): array
    {
        $keys = resolve(ResourceRegistry::class)->keys();

        if (! $user instanceof User || ! $user->currentAccessToken() instanceof ApiToken) {
            return $keys;
        }

        return array_values(array_filter($keys, static fn (string $key): bool => $user->tokenCan('read:'.$key)));
    }

    /**
     * The member, once allowed into their organization. Authorizing runs inside
     * the organization context so a refusal can be audited against it.
     *
     * @return list{User, Organization}
     *
     * @throws AuthenticationException|AuthorizationException
     */
    protected function authorizedMember(Request $request): array
    {
        [$user, $organization] = $this->member($request);

        resolve(OrganizationContext::class)->runAs($organization, fn () => $this->authorizeFor($user, 'view', $organization));

        return [$user, $organization];
    }
}
