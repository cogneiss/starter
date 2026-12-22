<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Install\Pruner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;

/**
 * Prunes the layers a new project does not want, once, right after
 * `laravel new --using=cogneiss/starter`. It refuses to run without the marker
 * that create-project writes, so it cannot be pointed at the kit itself, and it
 * deletes its own files when it is done. Defaults keep everything.
 */
#[Description('Prune the layers this project does not use (run once, on a fresh install)')]
#[Signature('starter:install {--no-ai : Remove the AI layer} {--no-billing : Remove the Stripe billing layer} {--tenancy= : Organization resolver: session, subdomain or single} {--dry-run : List the steps without taking them} {--force : Run without the fresh-install marker} {--skip-composer : Leave composer.json packages alone}')]
final class StarterInstallCommand extends Command
{
    private const array RESOLVERS = ['session', 'subdomain', 'single'];

    public function handle(): int
    {
        $marker = base_path(config()->string('install.marker'));

        if (! is_file($marker) && ! $this->option('force')) {
            $this->components->error('Not a fresh install: the marker file is missing. Nothing was changed. Pass --force to run anyway.');

            return self::FAILURE;
        }

        $tenancy = $this->tenancy();

        if ($tenancy === null) {
            $this->components->error('--tenancy must be one of: '.implode(', ', self::RESOLVERS).'.');

            return self::FAILURE;
        }

        $pruner = new Pruner(base_path(), config()->array('install.layers'));
        $layers = $this->layers();

        $this->listSteps($pruner, $layers);

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $pruner->setEnv('ORGANIZATIONS_RESOLVER', $tenancy);
        $packages = $this->prune($pruner, $layers);
        File::delete($marker);
        $this->removePackages($packages);

        // Only `self` removed means no Data class went, so the types still match.
        if ($layers !== ['self']) {
            $this->refreshTypes();
        }

        $this->components->info('Done. Run: composer setup');

        return self::SUCCESS;
    }

    /**
     * The layers to apply. Always in this order: a later layer's cuts are
     * written to fit what an earlier one left.
     *
     * @return list<string>
     */
    private function layers(): array
    {
        $removeAi = $this->option('no-ai') || ($this->input->isInteractive() && ! confirm('Keep the AI layer?', true));

        $removeBilling = $this->option('no-billing') || ($this->input->isInteractive() && ! confirm('Keep billing (Stripe)?', true));

        return array_keys(array_filter(['ai' => $removeAi, 'billing' => $removeBilling, 'self' => true]));
    }

    /**
     * @param  list<string>  $layers
     */
    private function listSteps(Pruner $pruner, array $layers): void
    {
        foreach ($layers as $layer) {
            foreach ($pruner->plan($layer) as $step) {
                $this->line(($this->option('dry-run') ? '[dry-run] ' : '').$step);
            }
        }
    }

    /**
     * @param  list<string>  $layers
     * @return list<string> The composer packages the applied layers no longer need.
     */
    private function prune(Pruner $pruner, array $layers): array
    {
        $packages = [];

        foreach ($layers as $layer) {
            $pruner->apply($layer);
            $packages = [...$packages, ...$pruner->composerPackages($layer)];
        }

        return $packages;
    }

    /**
     * @param  list<string>  $packages
     */
    private function removePackages(array $packages): void
    {
        if ($packages !== [] && ! $this->option('skip-composer')) {
            Process::path(base_path())->forever()->run(['composer', 'remove', ...$packages, '--no-interaction'])->throw();
        }
    }

    /**
     * Regenerate the committed TypeScript types. A fresh process, because this
     * one still has the pruned classes loaded. A failure leaves a stale file
     * and nothing worse, so it prints the command instead of failing the run.
     */
    private function refreshTypes(): void
    {
        if (Process::path(base_path())->forever()->run([PHP_BINARY, 'artisan', 'typescript:transform'])->failed()) {
            $this->components->warn('The TypeScript types were not regenerated. Run: php artisan typescript:transform');
        }
    }

    /**
     * The resolver from `--tenancy`, a prompt or the default; null when the
     * option names an unknown one.
     */
    private function tenancy(): ?string
    {
        $requested = $this->option('tenancy');

        if ($requested !== null) {
            return in_array($requested, self::RESOLVERS, true) ? $requested : null;
        }

        if (! $this->input->isInteractive()) {
            return 'session';
        }

        $picked = select('How do organizations resolve?', self::RESOLVERS, 'session', hint: 'Every account always has an organization; this picks how a request finds it.');

        return is_string($picked) ? $picked : 'session';
    }
}
