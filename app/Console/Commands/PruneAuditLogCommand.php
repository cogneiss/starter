<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditChain;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Deletes audit entries past the retention window, at the query layer, across
 * every organization — the one sanctioned eraser of audit history.
 *
 * A chained organization loses only the oldest unbroken run of expired rows,
 * and the chain's anchor moves to the hash of the last row deleted in the same
 * transaction, so audit:verify still passes on what is left.
 *
 * Known limit: a row whose created_at is older than the cutoff but whose id is
 * newer than a row inside the window (a backdated write) is kept until the
 * rows before it expire. Upgrade path: anchor per deleted gap instead of per
 * prefix.
 */
#[Description('Delete audit log entries past the retention window')]
#[Signature('audit:prune')]
final class PruneAuditLogCommand extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subDays(config()->integer('audit.retention'));

        $deleted = 0;

        foreach (DB::table('activity_log')->where('created_at', '<=', $cutoff)->distinct()->pluck('organization_id') as $organizationId) {
            $deleted += DB::transaction(fn (): int => $this->prune(is_string($organizationId) ? $organizationId : null, $cutoff));
        }

        $this->components->info(sprintf('Pruned %d audit log row(s).', $deleted));

        return self::SUCCESS;
    }

    private function prune(?string $organizationId, CarbonInterface $cutoff): int
    {
        $rows = fn (): Builder => DB::table('activity_log')->when(
            $organizationId === null,
            fn (Builder $query): Builder => $query->whereNull('organization_id'),
            fn (Builder $query): Builder => $query->where('organization_id', $organizationId),
        );

        $chain = AuditChain::query()->where('chain_key', AuditChain::keyFor($organizationId))->lockForUpdate()->first();

        if (! $chain instanceof AuditChain) {
            return $rows()->where('created_at', '<=', $cutoff)->delete();
        }

        $firstKept = $rows()->where('created_at', '>', $cutoff)->min('id');

        $expired = fn (): Builder => $rows()->when($firstKept !== null, fn (Builder $query): Builder => $query->where('id', '<', $firstKept));

        $last = $expired()->orderByDesc('id')->first(['id', 'hash']);

        if ($last === null) {
            return 0;
        }

        $deleted = $expired()->delete();

        if ($last->hash !== null) {
            $chain->forceFill([
                'anchor_hash' => $last->hash,
                'anchor_activity_id' => $last->id,
                'anchored_at' => Date::now(),
            ])->save();
        }

        return $deleted;
    }
}
