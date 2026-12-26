<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\SummarizeRevenue;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform revenue: MRR now from the rows, its history from the daily snapshots.
 * A 404 while billing is off, like every billing screen.
 */
final readonly class AdminRevenueController
{
    public function __invoke(#[CurrentUser] User $user, SummarizeRevenue $summary): Response
    {
        abort_unless(config()->boolean('billing.enabled'), 404);

        Activity::query()->create([
            'organization_id' => null,
            'log_name' => 'admin',
            'description' => 'viewed admin revenue for platform',
            'event' => 'viewed',
            'causer_type' => $user->getMorphClass(),
            'causer_id' => $user->id,
        ]);

        return Inertia::render('admin/revenue', [
            'revenue' => $summary->current(),
            'daily' => Inertia::defer(fn (): array => $summary->daily()),
            'monthly' => Inertia::defer(fn (): array => $summary->monthly()),
        ]);
    }
}
