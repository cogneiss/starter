<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\AccessRequestStatus;
use App\Models\OrganizationAccessRequest;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('AccessRequest')]
final class AccessRequestData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public AccessRequestStatus $status,
        public string $createdAt,
        public ?string $decidedAt,
    ) {}

    public static function fromModel(OrganizationAccessRequest $request): self
    {
        return new self(
            id: $request->id,
            name: $request->user->name,
            email: $request->user->email,
            status: $request->status,
            createdAt: $request->created_at->toIso8601String(),
            decidedAt: $request->decided_at?->toIso8601String(),
        );
    }
}
