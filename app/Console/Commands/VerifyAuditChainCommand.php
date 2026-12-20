<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditChain;
use App\Support\AuditChain\Hasher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Walks every audit hash chain in id order and reports the first row that no
 * longer fits: a hash that does not recompute, a link to the wrong row, a null
 * hash after the chain began, or a tail that was cut off. Names the chain and
 * the row id and never prints row contents.
 */
#[Description('Verify the audit log hash chains')]
#[Signature('audit:verify {--organization= : Only this organization id, or "platform" for the platform chain}')]
final class VerifyAuditChainCommand extends Command
{
    public function handle(Hasher $hasher): int
    {
        $only = $this->option('organization');

        $chains = AuditChain::query()
            ->when(is_string($only) && $only !== '', fn ($query) => $query->where('chain_key', $only === 'platform' ? 'platform' : AuditChain::keyFor($only)))
            ->orderBy('chain_key')
            ->get();

        $failed = 0;

        foreach ($chains as $chain) {
            $badRowId = $this->firstBadRow($chain, $hasher);

            if ($badRowId === false) {
                continue;
            }

            $failed++;
            $this->components->error(sprintf('Audit chain %s failed at row %s.', $chain->chain_key, $badRowId ?? 'none (the tail is missing)'));
        }

        if ($failed === 0) {
            $this->components->info(sprintf('Verified %d audit chain(s).', $chains->count()));
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return int|false|null the first bad row id, null when only the tail is wrong, false when the chain is intact
     */
    private function firstBadRow(AuditChain $chain, Hasher $hasher): int|false|null
    {
        $expectedPrevious = $chain->anchor_hash;
        $lastHash = $chain->anchor_hash;
        $began = false;

        $rows = DB::table('activity_log')
            ->when(
                $chain->organization_id === null,
                fn (Builder $query): Builder => $query->whereNull('organization_id'),
                fn (Builder $query): Builder => $query->where('organization_id', $chain->organization_id),
            )
            ->orderBy('id')
            ->cursor();

        foreach ($rows as $row) {
            $data = get_object_vars($row);
            $id = is_numeric($data['id']) ? (int) $data['id'] : 0;

            if ($data['hash'] === null) {
                if ($began) {
                    return $id;
                }

                continue;
            }

            $hash = is_string($data['hash']) ? $data['hash'] : '';
            $previous = is_string($data['previous_hash']) ? $data['previous_hash'] : '';

            if ($previous !== $expectedPrevious || $hash !== $hasher->hash($previous, $data)) {
                return $id;
            }

            $began = true;
            $expectedPrevious = $hash;
            $lastHash = $hash;
        }

        return $lastHash === $chain->head_hash ? false : $chain->head_activity_id;
    }
}
