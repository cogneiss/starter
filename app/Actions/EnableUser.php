<?php

declare(strict_types=1);

namespace App\Actions;

use App\Concerns\ChangesUserStatus;
use App\Models\User;
use App\Support\RowSecurity;
use Illuminate\Support\Facades\DB;

final readonly class EnableUser
{
    use ChangesUserStatus;

    /**
     * Switch an account back on. It does not ask the seat guard: a platform
     * decision is not blocked by a full organization, and the seats are
     * recounted instead. An anonymised account is never found, so it never
     * revives.
     */
    public function handle(User $admin, User $target): void
    {
        RowSecurity::bypass(function () use ($admin, $target): void {
            DB::transaction(function () use ($admin, $target): void {
                $locked = $this->lockTarget($admin, $target);

                if ($locked->is_active) {
                    return;
                }

                $locked->forceFill(['is_active' => true])->save();

                $this->record($admin, $locked, true);
            });
        });
    }
}
