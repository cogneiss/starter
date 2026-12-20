<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Activity;
use App\Models\AuditChain;
use App\Support\AuditChain\Hasher;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Chains one audit row onto its organization's chain (or the platform chain)
 * and runs the insert in the same transaction. The chain row is locked first,
 * so two writers cannot both take the same head and id order within a chain is
 * chain order.
 */
final readonly class AppendToAuditChain
{
    public function __construct(private Hasher $hasher) {}

    /**
     * @param  Closure(): bool  $insert  writes the row, after its hashes are set
     */
    public function handle(Activity $activity, Closure $insert): bool
    {
        return DB::transaction(function () use ($activity, $insert): bool {
            $chain = $this->lockedChain($activity->organization_id);

            $activity->updateTimestamps();

            $hash = $this->hasher->hash($chain->head_hash, $activity->getAttributes());
            $activity->setAttribute('previous_hash', $chain->head_hash);
            $activity->setAttribute('hash', $hash);

            $inserted = $insert();

            $chain->forceFill(['head_hash' => $hash, 'head_activity_id' => $activity->getKey()])->save();

            return $inserted;
        });
    }

    private function lockedChain(?string $organizationId): AuditChain
    {
        $key = AuditChain::keyFor($organizationId);

        AuditChain::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'chain_key' => $key,
            'organization_id' => $organizationId,
            'head_hash' => Hasher::GENESIS,
            'anchor_hash' => Hasher::GENESIS,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return AuditChain::query()->where('chain_key', $key)->lockForUpdate()->sole();
    }
}
