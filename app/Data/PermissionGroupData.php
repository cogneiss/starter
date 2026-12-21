<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\PermissionCatalog;
use App\Support\PermissionDefinition;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The catalog permissions of one group, in catalog order.
 */
#[TypeScript('PermissionGroup')]
final class PermissionGroupData extends Data
{
    /**
     * @param  list<PermissionOptionData>  $permissions
     */
    public function __construct(
        public string $group,
        public array $permissions,
    ) {}

    /**
     * @param  callable(string): bool  $holds
     * @return list<self>
     */
    public static function fromCatalog(callable $holds): array
    {
        $groups = [];

        foreach (PermissionCatalog::all() as $definition) {
            $groups[$definition->group][] = self::option($definition, $holds);
        }

        return array_map(
            static fn (string $group, array $options): self => new self($group, $options),
            array_keys($groups),
            $groups,
        );
    }

    /**
     * @param  callable(string): bool  $holds
     */
    private static function option(PermissionDefinition $definition, callable $holds): PermissionOptionData
    {
        return new PermissionOptionData($definition->name, $definition->label, $definition->description, $holds($definition->name));
    }
}
