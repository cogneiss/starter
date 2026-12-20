<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditChain;
use App\Support\AuditChain\Hasher;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Deletes audit entries past the retention window, at the query layer, across
 * every organization — the one sanctioned eraser of audit history.
 *
 * A chained organization loses only the oldest unbroken run of expired rows,
 * and the chain's anchor moves to the hash of the last row deleted in the same
 * transaction, so audit:verify still passes on what is left.
 *
 * Before it deletes, it recomputes the chain from the current anchor over the
 * rows about to go. A row whose hash no longer fits (an edit, or a backdated
 * created_at that pulls a tampered row into the window) aborts the whole run:
 * nothing is deleted and the command fails.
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
    public function handle(Hasher $hasher): int
    {
        $cutoff = now()->subDays(config()->integer('audit.retention'));

        try {
            $deleted = DB::transaction(function () use ($cutoff, $hasher): int {
                $total = 0;

                foreach (DB::table('activity_log')->where('created_at', '<=', $cutoff)->distinct()->pluck('organization_id') as $organizationId) {
                    $total += $this->prune(is_string($organizationId) ? $organizationId : null, $cutoff, $hasher);
                }

                return $total;
            });
        } catch (RuntimeException $runtimeException) {
            $this->components->error($runtimeException->getMessage().' Nothing was pruned.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('Pruned %d audit log row(s).', $deleted));

        return self::SUCCESS;
    }

    private function prune(?string $organizationId, CarbonInterface $cutoff, Hasher $hasher): int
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

        $this->assertIntact($expired()->orderBy('id')->cursor(), $chain, $hasher);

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

    /**
     * @param  iterable<object>  $rows  the rows about to be deleted, in id order
     *
     * @throws RuntimeException when a row does not fit the chain
     */
    private function assertIntact(iterable $rows, AuditChain $chain, Hasher $hasher): void
    {
        $expectedPrevious = $chain->anchor_hash;
        $began = false;

        foreach ($rows as $row) {
            $data = get_object_vars($row);

            if ($data['hash'] === null && ! $began) {
                continue;
            }

            $hash = is_string($data['hash']) ? $data['hash'] : '';
            $previous = is_string($data['previous_hash']) ? $data['previous_hash'] : '';

            if ($previous !== $expectedPrevious || $hash !== $hasher->hash($previous, $data)) {
                throw new RuntimeException(sprintf('Audit chain %s failed at row %s.', $chain->chain_key, is_numeric($data['id']) ? (int) $data['id'] : 0));
            }

            $began = true;
            $expectedPrevious = $hash;
        }
    }
}
