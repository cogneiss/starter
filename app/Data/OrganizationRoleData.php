<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Role;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A role as the role builder shows it. A protected role is listed with its
 * permissions but is read-only, and `editable` says so for this viewer.
 */
#[TypeScript('OrganizationRole')]
final class OrganizationRoleData extends Data
{
    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $protected,
        public bool $editable,
        public array $permissions,
        public int $memberCount,
    ) {}

    public static function fromModel(Role $role, bool $editable, int $memberCount): self
    {
        /** @var list<string> $permissions */
        $permissions = $role->permissions->pluck('name')->sort()->values()->all();

        return new self(
            id: $role->id,
            name: $role->name,
            protected: $role->protected,
            editable: $editable,
            permissions: $permissions,
            memberCount: $memberCount,
        );
    }
}
