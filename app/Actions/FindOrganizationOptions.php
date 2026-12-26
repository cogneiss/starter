<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final readonly class FindOrganizationOptions
{
    /**
     * A picker holds at most this many matches, so the page stays the same size
     * however many organizations the platform has. A search narrows it.
     */
    public const int PICKER_LIMIT = 20;

    /**
     * The organizations matching a search by name, plus the one already chosen
     * so a picker can still show it when the search no longer returns it.
     *
     * @return Collection<int, array{id: string, name: string}>
     */
    public function handle(string $search, ?string $selectedId = null): Collection
    {
        $matches = Organization::query()
            ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('name', '%'.$search.'%'))
            ->orderBy('name')
            ->limit(self::PICKER_LIMIT)
            ->get(['id', 'name']);

        if ($selectedId !== null && $selectedId !== '' && $matches->doesntContain('id', $selectedId)) {
            $selected = Organization::query()->find($selectedId, ['id', 'name']);

            if ($selected instanceof Organization) {
                $matches->push($selected);
            }
        }

        return $matches
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (Organization $organization): array => ['id' => $organization->id, 'name' => $organization->name])
            ->values();
    }
}
