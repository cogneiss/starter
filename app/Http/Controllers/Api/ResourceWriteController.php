<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\KnownFeatures;
use App\Exceptions\SeatLimitReached;
use App\Http\Controllers\Concerns\ListsResources;
use App\Models\Organization;
use App\Models\User;
use App\Resources\ResourceRegistry;
use App\Resources\WritableResource;
use App\Support\OrganizationContext;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Laravel\Pennant\Feature;

/**
 * The write API: one controller for every registered resource that is also a
 * `WritableResource`.
 *
 * It answers in the same order the read API does. An unknown key is a 404, a
 * resource that cannot be written is a 405, a token without `write:<key>` is a
 * 403, a record outside the token's organization is a 404, and only then does
 * the policy of the token's user decide. Input is validated against the
 * resource's own rules and only the validated keys reach the resource, so a
 * request can never set a column the rules did not name.
 */
final readonly class ResourceWriteController
{
    use ListsResources;

    public const string PLAN_FEATURE_UNAVAILABLE = 'plan_feature_unavailable';

    #[ExcludeRouteFromDocs]
    public function store(Request $request, OrganizationContext $context, string $resource): JsonResponse
    {
        $definition = $this->definition($request, $resource);
        $actor = $this->actor($request);

        $organization = $context->get();
        assert($organization instanceof Organization);

        Gate::forUser($actor)->authorize('create', $definition->model());

        $validated = $request->validate($definition->storeRules());

        $record = $this->guarded(fn (): Model => $definition->store($organization, $actor, $validated));

        return new JsonResponse($definition->dataClass()::from($record), Response::HTTP_CREATED);
    }

    #[ExcludeRouteFromDocs]
    public function update(Request $request, string $resource, string $id): JsonResponse
    {
        $definition = $this->definition($request, $resource);
        $actor = $this->actor($request);

        $record = $this->findListed($definition->key(), $id);

        Gate::forUser($actor)->authorize('update', $record);

        $validated = $request->validate($definition->updateRules());

        $updated = $this->guarded(fn (): Model => $definition->update($record, $actor, $validated));

        return new JsonResponse($definition->dataClass()::from($updated));
    }

    #[ExcludeRouteFromDocs]
    public function destroy(Request $request, string $resource, string $id): Response
    {
        $definition = $this->definition($request, $resource);
        $actor = $this->actor($request);

        $record = $this->findListed($definition->key(), $id);

        Gate::forUser($actor)->authorize('delete', $record);

        $definition->destroy($record, $actor);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * Unknown keys 404 before any ability is read, so an unauthorized probe
     * cannot map which keys exist. A key that exists but is read-only is a 405
     * for every token, whatever abilities it holds.
     */
    private function definition(Request $request, string $key): WritableResource
    {
        $registry = resolve(ResourceRegistry::class);

        abort_unless(in_array($key, $registry->keys(), true), 404);

        $definition = $registry->get($key);

        abort_unless($definition instanceof WritableResource, 405);

        abort_unless($request->user()?->tokenCan('write:'.$key) === true, 403);

        if (! Feature::active(KnownFeatures::WriteApi->value)) {
            throw new HttpResponseException(new JsonResponse([
                'message' => __('ui.plan_gate.api_unavailable'),
                'code' => self::PLAN_FEATURE_UNAVAILABLE,
            ], 403));
        }

        return $definition;
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        assert($actor instanceof User);

        return $actor;
    }

    /**
     * A refusal for want of a seat is an ordinary 422 with one more field, so a
     * client can branch on `code` instead of matching a sentence.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function guarded(callable $write): mixed
    {
        try {
            return $write();
        } catch (SeatLimitReached $seatLimitReached) {
            $seatLimitReached->response = new JsonResponse([
                'message' => $seatLimitReached->getMessage(),
                'errors' => $seatLimitReached->errors(),
                'code' => SeatLimitReached::CODE,
            ], 422);

            throw $seatLimitReached;
        }
    }
}
