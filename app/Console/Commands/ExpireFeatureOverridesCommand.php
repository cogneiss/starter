<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\FeatureOverride;
use App\Support\RowSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Delete feature overrides whose expiry has passed')]
#[Signature('app:expire-feature-overrides')]
final class ExpireFeatureOverridesCommand extends Command
{
    public function handle(): int
    {
        $expired = FeatureOverride::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());

        // Sweeps every organization, so it runs across the row security policy.
        $deleted = RowSecurity::bypass(function () use ($expired): int {
            $count = $expired->count();

            $expired->delete();

            return $count;
        });

        $this->components->info(sprintf('Deleted %d expired feature override(s).', $deleted));

        return self::SUCCESS;
    }
}
