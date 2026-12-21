<?php

declare(strict_types=1);

namespace App\Resources;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A resource the write API may change. Registering a resource publishes it
 * read-only; implementing this interface as well is the one extra step that
 * adds `POST`, `PATCH` and `DELETE` and the `write:<key>` token ability.
 *
 * Every method goes through an Action, so the API cannot do anything the web
 * screen could not. The controller has already validated the input against
 * `storeRules()` or `updateRules()` and checked the policy on the token's user;
 * only validated keys reach these methods.
 */
interface WritableResource extends ResourceContract
{
    /**
     * @param  array<array-key, mixed>  $validated
     */
    public function store(Organization $organization, User $actor, array $validated): Model;

    /**
     * @param  array<array-key, mixed>  $validated
     */
    public function update(Model $record, User $actor, array $validated): Model;

    public function destroy(Model $record, User $actor): void;

    /**
     * @return array<string, array<mixed>|string>
     */
    public function storeRules(): array;

    /**
     * @return array<string, array<mixed>|string>
     */
    public function updateRules(): array;
}
