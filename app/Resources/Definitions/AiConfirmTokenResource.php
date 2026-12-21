<?php

declare(strict_types=1);

namespace App\Resources\Definitions;

use App\Data\AiConfirmTokenData;
use App\Enums\FilterType;
use App\Models\AiConfirmToken;
use App\Models\User;
use App\Policies\AiConfirmTokenPolicy;
use App\Resources\ResourceColumn;
use App\Resources\ResourceContract;
use App\Support\ResourceFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

final class AiConfirmTokenResource implements ResourceContract
{
    public function key(): string
    {
        return 'ai-confirm-tokens';
    }

    public function label(): string
    {
        return 'AI confirmations';
    }

    public function model(): string
    {
        return AiConfirmToken::class;
    }

    public function dataClass(): string
    {
        return AiConfirmTokenData::class;
    }

    public function policy(): string
    {
        return AiConfirmTokenPolicy::class;
    }

    /**
     * A proposal has a page in the inbox: what it asks, and the audit rows of
     * the run that raised it. A record not saved yet has no page, so it points
     * at the inbox.
     */
    public function url(Model $record): string
    {
        if (! $record->exists) {
            return route('ai-proposal.index');
        }

        return route('ai-proposal.show', ['proposal' => $record->getKey()]);
    }

    /**
     * @return list<string>
     */
    public function searchable(): array
    {
        return ['summary', 'action'];
    }

    /**
     * A confirmation is answered while it is fresh, so newest first.
     *
     * @return list<string>
     */
    public function sortable(): array
    {
        return ['created_at', 'summary', 'action'];
    }

    /**
     * @return list<ResourceFilter>
     */
    public function filters(): array
    {
        return [
            new ResourceFilter(
                key: 'status',
                label: __('Status'),
                type: FilterType::MultiSelect,
                column: 'consumed_at',
                options: ['pending', 'confirmed', 'expired'],
                using: $this->narrowToStatus(...),
            ),
        ];
    }

    /**
     * @return list<ResourceColumn>
     */
    public function columns(): array
    {
        return [
            new ResourceColumn(key: 'summary', label: __('Summary')),
            new ResourceColumn(key: 'action', label: __('Action')),
            new ResourceColumn(key: 'created_at', label: __('Raised')),
        ];
    }

    /**
     * @return list<string>
     */
    public function includes(): array
    {
        return [];
    }

    public function recordLabel(Model $record): string
    {
        assert($record instanceof AiConfirmToken);

        return $record->summary;
    }

    public function recordDescription(Model $record): string
    {
        assert($record instanceof AiConfirmToken);

        return $record->action;
    }

    /**
     * A confirmation is addressed to one person, so the organization scope the
     * model carries is not enough on its own: the acting user is part of the
     * where clause, matching what AiConfirmTokenPolicy::view allows. An
     * administrator is let past it by AiConfirmTokenPolicy::viewAll. No signed
     * in user means no rows.
     *
     * @return Builder<AiConfirmToken>
     */
    public function scopedQuery(): Builder
    {
        $query = AiConfirmToken::query();

        $user = auth()->user();

        if ($user instanceof User && Gate::forUser($user)->allows('viewAll', AiConfirmToken::class)) {
            return $query;
        }

        return $query->where('user_id', auth()->id());
    }

    /**
     * Status is not a column: a spent token is confirmed, an unspent one past
     * its expiry is expired, and the rest is pending.
     *
     * @param  Builder<covariant Model>  $query
     * @param  string|bool|array<int|string, int|float|string|null>  $statuses
     */
    private function narrowToStatus(Builder $query, string|bool|array $statuses): void
    {
        $wanted = is_array($statuses) ? $statuses : [$statuses];

        $query->where(function (Builder $any) use ($wanted): void {
            foreach ($wanted as $status) {
                if ($status === 'confirmed') {
                    $any->orWhereNotNull('consumed_at');
                } elseif ($status === 'expired') {
                    $any->orWhere(fn (Builder $one) => $one->whereNull('consumed_at')->where('expires_at', '<=', now()));
                } elseif ($status === 'pending') {
                    $any->orWhere(fn (Builder $one) => $one->whereNull('consumed_at')->where('expires_at', '>', now()));
                }
            }
        });
    }
}
