<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\AiAuditStatus;
use App\Models\AiAuditLog;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One audit row of the agent run that raised a proposal. Tool arguments stay
 * on the server; the names of the tools the step asked for are enough to read
 * what the run did.
 */
#[TypeScript('AiProposalRunEntry')]
final class AiProposalRunEntryData extends Data
{
    /**
     * @param  list<string>  $tool_calls
     */
    public function __construct(
        public string $id,
        public string $agent,
        public AiAuditStatus $status,
        public array $tool_calls,
        public string $created_at,
    ) {}

    public static function fromModel(AiAuditLog $log): self
    {
        return new self(
            id: $log->id,
            agent: class_basename($log->agent),
            status: $log->status,
            tool_calls: array_values(array_filter($log->tool_calls ?? [], is_string(...))),
            created_at: $log->created_at->toIso8601String(),
        );
    }
}
