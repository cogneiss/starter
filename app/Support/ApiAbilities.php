<?php

declare(strict_types=1);

namespace App\Support;

use App\Resources\ResourceContract;
use App\Resources\ResourceRegistry;
use App\Resources\WritableResource;

/**
 * The abilities an API token may hold, derived from the resource registry at
 * call time. Registering a resource adds its `read:<key>` ability everywhere —
 * the create form, validation and the catalogue — with no code change here, and
 * a resource that is also a `WritableResource` adds `write:<key>`. A write
 * ability never implies the read one: a token holds each on its own.
 * `mcp:use` opens the remote MCP endpoint and nothing more: what a client can
 * read there is still bound by the token's `read:<key>` abilities.
 */
final class ApiAbilities
{
    public const string MCP_USE = 'mcp:use';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            ...array_map(
                static fn (string $key): string => 'read:'.$key,
                resolve(ResourceRegistry::class)->keys(),
            ),
            ...array_map(
                static fn (WritableResource $resource): string => 'write:'.$resource->key(),
                self::writable(),
            ),
            self::MCP_USE,
        ];
    }

    /**
     * @return list<WritableResource>
     */
    private static function writable(): array
    {
        return array_values(array_filter(
            resolve(ResourceRegistry::class)->all(),
            static fn (ResourceContract $resource): bool => $resource instanceof WritableResource,
        ));
    }
}
