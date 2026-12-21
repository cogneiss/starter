<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\DecideWaitlistEntry;
use App\Data\WaitlistEntryData;
use App\Enums\WaitlistStatus;
use App\Http\Requests\DecideWaitlistEntryRequest;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The waitlist admin page. Reaching it already took the platform gate, so a
 * non-admin gets a 404 like the rest of `/admin`, and an unknown id is a 404
 * through route binding.
 */
final readonly class AdminWaitlistController
{
    public function index(Request $request): Response
    {
        $status = WaitlistStatus::tryFrom($request->string('status')->value());

        // Known limit: the newest 200 entries, no paging. Paging the list through ResourceQuery is the upgrade.
        $entries = WaitlistEntry::query()
            ->when($status instanceof WaitlistStatus, fn (Builder $query) => $query->where('status', $status))
            ->latest()
            ->limit(200)
            ->get()
            ->map(WaitlistEntryData::fromEntry(...))
            ->all();

        return Inertia::render('admin/waitlist', [
            'entries' => $entries,
            'status' => $status,
        ]);
    }

    public function update(DecideWaitlistEntryRequest $request, WaitlistEntry $waitlistEntry, #[CurrentUser] User $admin, DecideWaitlistEntry $decide): RedirectResponse
    {
        $decide->handle($admin, $waitlistEntry, WaitlistStatus::from($request->string('status')->value()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.waitlist.decided')]);

        return back();
    }
}
