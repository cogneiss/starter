<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditChain;
use App\Support\AuditChain\Hasher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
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
            ->when(is_string($only) && $only !== '', fn (EloquentBuilder $query) => $query->where('chain_key', $only === 'platform' ? 'platform' : AuditChain::keyFor($only)))
            ->orderBy('chain_key')
            ->get();

        $failed = $this->failOrphanedChains($chains, is_string($only) && $only !== '' ? $only : null);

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
     * A chain with hashed rows but no audit_chains row was deleted, which hides
     * whatever was done to its rows. Reports each one.
     *
     * @param  Collection<int, AuditChain>  $chains
     * @return int how many hashed chains have no chain row
     */
    private function failOrphanedChains(Collection $chains, ?string $only): int
    {
        $known = $chains->pluck('chain_key')->all();
        $orphaned = 0;

        $ids = DB::table('activity_log')->whereNotNull('hash')->distinct()->pluck('organization_id');

        foreach ($ids as $organizationId) {
            $id = is_string($organizationId) ? $organizationId : null;
            $key = AuditChain::keyFor($id);

            if (in_array($key, $known, true) || ($only !== null && $key !== ($only === 'platform' ? 'platform' : AuditChain::keyFor($only)))) {
                continue;
            }

            $orphaned++;
            $this->components->error(sprintf('Audit chain %s has hashed rows but no chain record.', $key));
        }

        return $orphaned;
    }

    /**
     * @param  array<mixed>  $data
     */
    private function breaksChain(array $data, string $hash, ?string $expectedPrevious, Hasher $hasher): bool
    {
        $previous = is_string($data['previous_hash']) ? $data['previous_hash'] : '';

        return $previous !== $expectedPrevious || $hash !== $hasher->hash($previous, $data);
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

            if ($this->breaksChain($data, $hash, $expectedPrevious, $hasher)) {
                return $id;
            }

            $began = true;
            $expectedPrevious = $hash;
            $lastHash = $hash;
        }

        return $lastHash === $chain->head_hash ? false : $chain->head_activity_id;
    }
}
