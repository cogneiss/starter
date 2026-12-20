<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateConfirmToken;
use App\Ai\Blocks\ConfirmBlock;
use App\Ai\ConfirmableActions;
use App\Data\AiConfirmTokenData;
use App\Data\AiProposalRunEntryData;
use App\Http\Controllers\Concerns\ListsResources;
use App\Models\AiAuditLog;
use App\Models\AiConfirmToken;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where a form block goes when it is submitted. It proposes the action and
 * answers with the confirm block for it; nothing is performed until the person
 * confirms, which is a second request against a second permission check.
 */
final readonly class AiProposalController
{
    use ListsResources;

    /**
     * The proposals waiting for a decision, and the ones already made. A member
     * sees their own; an administrator sees the organization's.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AiConfirmToken::class);

        return Inertia::render('ai-proposal/index', [
            'proposals' => $this->listResource(
                'ai-confirm-tokens',
                $request,
                $this->proposalRow(...),
                fn (Builder $query): Builder => $query->with('user'),
            ),
        ]);
    }

    /**
     * One proposal, with the audit rows of the run that raised it. Nothing here
     * writes: confirming is the existing `ai-confirm.store` route.
     */
    public function show(string $proposal): Response
    {
        $token = $this->findListed('ai-confirm-tokens', $proposal);
        assert($token instanceof AiConfirmToken);

        Gate::authorize('view', $token);

        $run = $token->run_id === null
            ? []
            : AiAuditLog::query()
                ->where('run_id', $token->run_id)->oldest()
                ->orderBy('step_number')
                ->get()
                ->map(AiProposalRunEntryData::fromModel(...))
                ->all();

        return Inertia::render('ai-proposal/show', [
            'proposal' => AiConfirmTokenData::fromModel($token),
            'run' => $run,
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $user, CreateConfirmToken $tokens): JsonResponse
    {
        $request->validate([
            'action' => ['required', 'string', Rule::in(array_keys(ConfirmableActions::all()))],
            'fields' => ['array'],
        ]);

        // Only the named fields of the action are ever proposed, so a payload
        // carrying integer keys is not a payload this can build an action from.
        $fields = array_filter(
            $request->array('fields'),
            is_string(...),
            ARRAY_FILTER_USE_KEY,
        );

        $token = $tokens->handle($user, $request->string('action')->toString(), $fields);

        return response()->json(new ConfirmBlock($token->id)->toArray());
    }

    private function proposalRow(Model $record): AiConfirmTokenData
    {
        assert($record instanceof AiConfirmToken);

        return AiConfirmTokenData::fromModel($record);
    }
}
