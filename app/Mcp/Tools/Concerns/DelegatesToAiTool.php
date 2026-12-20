<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use App\Mcp\Concerns\ResolvesMember;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Laravel\Ai\Contracts\Tool as AiTool;
use Laravel\Ai\Tools\Request as AiRequest;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Stringable;

/**
 * The whole of what an MCP tool in this application does.
 *
 * An MCP client is another entry point, not another set of rules: the tool it
 * calls is the same class the agent calls, run for the same member, inside the
 * same organization context. Everything that decides what may be read or
 * written lives in App\Ai\Tools and is not repeated here — a second copy of an
 * authorization check is a second place for it to be wrong.
 */
trait DelegatesToAiTool
{
    use ResolvesMember;

    /**
     * Answers a record tool call, once the resource is one the caller may read.
     * An unreadable key gets the answer an unknown key would.
     *
     * @param  Closure(User, Organization): AiTool  $delegate
     *
     * @throws AuthenticationException|AuthorizationException
     */
    protected function answerForResource(Request $request, Closure $delegate): Response
    {
        $key = $request->get('resource');

        if (! is_string($key) || ! in_array($key, $this->readableKeys($request->user()), true)) {
            return Response::error('Resource not found.');
        }

        return $this->answer($request, $delegate);
    }

    /**
     * @param  Closure(User, Organization): AiTool  $delegate
     *
     * @throws AuthenticationException|AuthorizationException
     */
    protected function answer(Request $request, Closure $delegate): Response
    {
        [$user, $organization] = $this->member($request);

        $answer = resolve(OrganizationContext::class)->runAs(
            $organization,
            fn (): string|Stringable => $delegate($user, $organization)->handle(new AiRequest($request->all())),
        );

        return Response::text((string) $answer);
    }
}
