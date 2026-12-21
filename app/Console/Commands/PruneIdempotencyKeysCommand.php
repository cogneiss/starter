<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ApiIdempotencyKey;
use App\Support\RowSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Deletes idempotency keys past their expiry, across every organization.
 */
#[Description('Delete API idempotency keys past their expiry')]
#[Signature('api:prune-idempotency-keys')]
final class PruneIdempotencyKeysCommand extends Command
{
    public function handle(): int
    {
        // The sweep spans every organization, so the policy is bypassed too.
        $deleted = RowSecurity::bypass(fn (): int => ApiIdempotencyKey::withoutOrganizationScope()
            ->where('expires_at', '<=', now())
            ->toBase()
            ->delete());

        $this->components->info(sprintf('Pruned %d idempotency key(s).', $deleted));

        return self::SUCCESS;
    }
}
