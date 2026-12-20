<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\AiProposalStatus;
use App\Models\AiConfirmToken;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the person is asked to confirm. The payload itself never crosses to the
 * client: the summary describes it, and the token id is what the confirm route
 * takes, so the browser cannot edit what will run.
 *
 * `can_confirm` is true only for the person the proposal is addressed to while
 * it is pending; an administrator reading someone else's proposal gets false.
 */
#[TypeScript('AiConfirmToken')]
final class AiConfirmTokenData extends Data
{
    public function __construct(
        public string $id,
        public string $action,
        public string $summary,
        public string $expires_at,
        public AiProposalStatus $status,
        public string $created_at,
        public ?string $proposed_by,
        public ?string $run_id,
        public bool $can_confirm,
    ) {}

    public static function fromModel(AiConfirmToken $token): self
    {
        $status = $token->status();

        return new self(
            id: $token->id,
            action: $token->action,
            summary: $token->summary,
            expires_at: $token->expires_at->toIso8601String(),
            status: $status,
            created_at: $token->created_at->toIso8601String(),
            proposed_by: $token->user->name,
            run_id: $token->run_id,
            can_confirm: $status === AiProposalStatus::Pending && $token->user_id === auth()->id(),
        );
    }
}
