<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\WaitlistStatus;
use App\Models\WaitlistEntry;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('WaitlistEntry')]
final class WaitlistEntryData extends Data
{
    public function __construct(
        public string $id,
        public string $email,
        public ?string $name,
        public WaitlistStatus $status,
        public string $created_at,
    ) {}

    public static function fromEntry(WaitlistEntry $entry): self
    {
        return new self(
            $entry->id,
            $entry->email,
            $entry->name,
            $entry->status,
            $entry->created_at->toIso8601String(),
        );
    }
}
