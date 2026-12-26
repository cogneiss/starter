<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\SummarizeRevenue;
use App\Models\Activity;
use App\Models\RevenueSnapshot;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform revenue: MRR now from the rows, its history from the daily snapshots.
 * A 404 while billing is off, like every billing screen.
 */
final readonly class AdminRevenueController
{
    public function __invoke(Request $request, #[CurrentUser] User $user, SummarizeRevenue $summary): Response
    {
        abort_unless(config()->boolean('billing.enabled'), 404);

        // The deferred series arrive as a partial reload of this same page: one view, one row.
        if (! $request->headers->has('X-Inertia-Partial-Data')) {
            Activity::query()->create([
                'organization_id' => null,
                'log_name' => 'admin',
                'description' => 'viewed admin revenue for platform',
                'event' => 'viewed',
                'causer_type' => $user->getMorphClass(),
                'causer_id' => $user->id,
            ]);
        }

        /** @var Collection<int, RevenueSnapshot>|null $snapshots */
        $snapshots = null;
        $series = function () use (&$snapshots, $summary): Collection {
            $snapshots ??= $summary->snapshots();

            return $snapshots;
        };

        return Inertia::render('admin/revenue', [
            'revenue' => $summary->current(...),
            'daily' => Inertia::defer(fn (): array => $summary->daily($series())),
            'monthly' => Inertia::defer(fn (): array => $summary->monthly($series())),
        ]);
    }
}
