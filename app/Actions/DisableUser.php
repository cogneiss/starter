<?php

declare(strict_types=1);

namespace App\Actions;

use App\Concerns\ChangesUserStatus;
use App\Models\ImpersonationLog;
use App\Models\User;
use App\Support\RowSecurity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class DisableUser
{
    use ChangesUserStatus;

    /**
     * Switch an account off: no web session, no remember-me, no API or MCP
     * token (those are refused while disabled, not revoked). Everything the
     * person owns stays, so EnableUser restores it.
     *
     * The locked rows hold every platform admin, and the acting admin must be
     * one of them and active, so a target that is a platform admin always has
     * another active platform admin beside it: nobody can be locked out by two
     * admins disabling each other at once, because the second to commit finds
     * itself inactive.
     *
     * Known limit: an open websocket stays connected until it reconnects.
     *
     * @throws ValidationException
     */
    public function handle(User $admin, User $target): void
    {
        RowSecurity::bypass(function () use ($admin, $target): void {
            DB::transaction(function () use ($admin, $target): void {
                $locked = $this->lockTarget($admin, $target);

                if ($locked->is($admin)) {
                    throw ValidationException::withMessages(['is_active' => __('ui.admin_users.error_self')]);
                }

                if (! $locked->is_active) {
                    return;
                }

                $locked->forceFill(['is_active' => false, 'remember_token' => Str::random(60)])->save();

                // An admin impersonating this user has a session row that carries
                // this user's id, so deleting the rows below signs that admin out
                // too. Their log is closed here with the target's own.
                DB::table('sessions')->where('user_id', $locked->id)->delete();

                ImpersonationLog::query()
                    ->where(fn (Builder $query) => $query
                        ->where('impersonator_user_id', $locked->id)
                        ->orWhere('impersonated_user_id', $locked->id))
                    ->whereNull('ended_at')
                    ->get()
                    ->each(fn (ImpersonationLog $log) => $log->forceFill(['ended_at' => now()])->save());

                $this->record($admin, $locked, false);
            });
        });
    }
}
