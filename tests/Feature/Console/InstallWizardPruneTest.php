<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * The prune is only real if what is left still starts. A copy of this checkout
 * is pruned in a real process, then asked to boot and list its routes. The
 * mutation patches it keeps must still apply, because the pruned project
 * inherits `MutationPatchesApplyTest`.
 */
it('prunes the AI layer and leaves an application that boots', function (): void {
    Process::preventStrayProcesses(false);

    $copy = sys_get_temp_dir().'/install-prune-'.getmypid();

    try {
        checkoutCopy($copy);
        File::put($copy.'/.starter-fresh', '');

        $install = Process::path($copy)->timeout(600)->run([
            PHP_BINARY, 'artisan', 'starter:install', '--no-ai', '--tenancy=single', '--skip-composer', '--no-interaction',
        ]);

        expect($install->successful())->toBeTrue($install->output().$install->errorOutput());

        foreach (['app/Ai', 'app/Mcp', 'config/ai.php', 'routes/ai.php', 'app/Models/AiMemory.php', '.starter-fresh', 'app/Console/Commands/StarterInstallCommand.php'] as $gone) {
            expect(file_exists($copy.'/'.$gone))->toBeFalse($gone);
        }

        expect(File::get($copy.'/.env.example'))->toContain('ORGANIZATIONS_RESOLVER=single')->not->toContain('OPENAI_API_KEY');

        foreach (File::glob($copy.'/tests/Mutations/*.patch') as $patch) {
            $check = Process::path($copy)->run(['git', 'apply', '--check', $patch]);

            expect($check->successful())->toBeTrue(basename($patch).': '.$check->errorOutput());
        }

        $routes = Process::path($copy)->timeout(600)->run([PHP_BINARY, 'artisan', 'route:list', '--json']);

        expect($routes->successful())->toBeTrue($routes->output().$routes->errorOutput())
            ->and($routes->output())->not->toContain('ai-draft.store')
            ->and($routes->output())->toContain('organization.api-usage');
    } finally {
        File::deleteDirectory($copy);
    }
})->group('slow');

/**
 * The whole gate on a pruned copy, too slow for every run: `composer test:prune`
 * runs it, and `bin/prune-check` starts that after a push that changes the
 * manifest. The copy links `vendor`, so a pruned package still autoloads there
 * and only the symbol search (s1) finds a reference to it.
 */
test('a pruned tree passes every gate', function (string $case, array $layers): void {
    Process::preventStrayProcesses(false);

    $copy = sys_get_temp_dir().'/install-prune-'.getmypid().'-'.$case;

    try {
        checkoutCopy($copy);
        File::put($copy.'/.starter-fresh', '');

        // PHPStan finds the autoloader from its real path, so a linked copy
        // would load this checkout's beside the pruned one and die.
        File::delete($copy.'/vendor/phpstan');
        File::copyDirectory(base_path('vendor/phpstan'), $copy.'/vendor/phpstan');

        prunedCommand($case, 'install', $copy, [
            PHP_BINARY, 'artisan', 'starter:install', ...array_map(static fn (string $layer): string => '--no-'.$layer, $layers),
            '--tenancy=single', '--skip-composer', '--no-interaction',
        ]);

        $ai = in_array('ai', $layers, true);
        $billing = in_array('billing', $layers, true);

        // s1, s3, s6 to s8, the quick ones first.
        expectNoPrunedSymbol($case, $copy, $layers);
        expectNoPrunedRoute($case, $copy, $ai, $billing);
        expectNoPrunedSettings($case, $copy, $ai, $billing);
        expectNoPruneGateLeft($case, $copy);
        expectComposerScriptsRunnable($case, $copy);

        if ($ai) {
            $servers = json_decode(File::get($copy.'/.mcp.json'), true, flags: JSON_THROW_ON_ERROR)['mcpServers'];

            expect(array_key_exists('starter-ai', $servers))->toBeFalse("{$case} install: .mcp.json still lists starter-ai");
        }

        // The kit's relaxed config, copied in only now that s7 has seen the
        // install remove it.
        File::copy(base_path('phpstan-pruned.neon'), $copy.'/phpstan-pruned.neon');
        prunedCommand($case, 's2', $copy, [PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '-c', 'phpstan-pruned.neon', '--memory-limit=2G', '--no-progress']);

        // The kit's own lint and dead-code gates, as a pruned project inherits them.
        prunedCommand($case, 's2', $copy, [PHP_BINARY, 'vendor/bin/pint', '--test']);
        prunedCommand($case, 's2', $copy, [PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '-c', 'phpstan-deadcode.neon', '--memory-limit=2G', '--no-progress']);

        // Before anything below regenerates it: the install left the file current.
        prunedCommand($case, 's4', $copy, [PHP_BINARY, 'vendor/bin/pest', 'tests/Unit/TypeScriptGenerationTest.php', '--compact', '--no-coverage'], [
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
        ]);

        // `--with-form` as vite.config.ts asks for: the pages call `.form()`.
        prunedCommand($case, 's4', $copy, [PHP_BINARY, 'artisan', 'wayfinder:generate', '--with-form']);
        prunedCommand($case, 's4', $copy, ['composer', 'typescript:generate']);
        prunedCommand($case, 's4', $copy, ['bunx', 'tsc', '--noEmit']);

        expectPrunedSmokeTests($case, $copy);
    } finally {
        File::deleteDirectory($copy);
    }
})->with([
    'no-ai' => ['no-ai', ['ai']],
    'no-billing' => ['no-billing', ['billing']],
    'no-ai+no-billing' => ['no-ai+no-billing', ['ai', 'billing']],
])->group('prune');

/**
 * Run a command in the pruned copy, failing with the case and the step.
 *
 * @param  list<string>  $command
 * @param  array<string, string>  $environment
 */
function prunedCommand(string $case, string $step, string $copy, array $command, array $environment = []): string
{
    $result = Process::path($copy)->env($environment)->timeout(900)->run($command);

    expect($result->successful())->toBeTrue("{$case} {$step}: ".$result->output().$result->errorOutput());

    return $result->output();
}

/**
 * s1: no file names a symbol of a pruned layer. `rg` exits 1 on no match.
 *
 * @param  list<string>  $layers
 */
function expectNoPrunedSymbol(string $case, string $copy, array $layers): void
{
    foreach ($layers as $layer) {
        foreach (config()->array("install.layers.{$layer}.symbols") as $symbol) {
            $found = Process::path($copy)->run([
                'rg', '-l', '-F', '-e', $symbol, 'app', 'bootstrap', 'config', 'routes', 'resources/js', 'database', 'tests',
            ]);

            expect($found->exitCode())->toBe(1, "{$case} s1: {$symbol} is still in ".$found->output().$found->errorOutput());
        }
    }
}

/**
 * s3: the application lists its routes and none of them belongs to a pruned layer.
 */
function expectNoPrunedRoute(string $case, string $copy, bool $ai, bool $billing): void
{
    $routes = json_decode(prunedCommand($case, 's3', $copy, [PHP_BINARY, 'artisan', 'route:list', '--json']), true, flags: JSON_THROW_ON_ERROR);

    $left = array_filter($routes, static function (array $route) use ($ai, $billing): bool {
        $name = (string) $route['name'];

        if ($billing && (str_starts_with($name, 'organization-billing.') || $name === 'billing.webhook')) {
            return true;
        }

        return $ai && ($name === 'organization-billing.credit-pack'
            || array_any(['ai/', 'mcp/', 'assistant', 'admin/ai-credits', 'settings/organization/ai-usage'], static fn (string $prefix): bool => str_starts_with((string) $route['uri'], $prefix)));
    });

    expect(array_column($left, 'uri'))->toBe([], "{$case} s3: routes of a pruned layer are still registered");
}

/**
 * s6 and s8: the settings of a pruned layer are gone.
 */
function expectNoPrunedSettings(string $case, string $copy, bool $ai, bool $billing): void
{
    if ($billing) {
        expectPrunedFileWithout($case, 's6', $copy, '.env.example', ['STRIPE_', 'BILLING_']);
    }

    if (! $ai) {
        return;
    }

    expectPrunedFileWithout($case, 's8', $copy, '.env.example', ['STRIPE_PRICE_AI_PACK_', 'BILLING_PRO_AI_CREDIT_']);

    // Gone altogether when billing is pruned too.
    if (File::exists($copy.'/config/billing.php')) {
        expectPrunedFileWithout($case, 's8', $copy, 'config/billing.php', ['ai_credit_micros', 'credit_packs']);
    }
}

/**
 * `toContain()` takes only needles, so a failure that names the case and step
 * has to come from here.
 *
 * @param  list<string>  $needles
 */
function expectPrunedFileWithout(string $case, string $step, string $copy, string $file, array $needles): void
{
    $contents = File::get($copy.'/'.$file);

    foreach ($needles as $needle) {
        expect(str_contains($contents, $needle))->toBeFalse("{$case} {$step}: {$file} still holds {$needle}");
    }
}

/**
 * s7: a pruned project keeps no trace of this gate.
 */
function expectNoPruneGateLeft(string $case, string $copy): void
{
    $found = Process::path($copy)->run(['rg', '-F', 'prune-check', '.githooks', 'composer.json', 'phpunit.xml', 'bin']);

    expect($found->exitCode())->toBe(1, "{$case} s7: ".$found->output().$found->errorOutput());

    expectPrunedFileWithout($case, 's7', $copy, 'composer.json', ['test:prune']);
    expectPrunedFileWithout($case, 's7', $copy, 'phpunit.xml', ['<group>prune</group>']);
    expectPrunedFileWithout($case, 's7', $copy, '.githooks/pre-push', ['prune']);

    foreach (['phpstan-pruned.neon', 'bin/prune-check', 'tests/Unit/Support/InstallManifestCompletenessTest.php'] as $gone) {
        expect(File::exists($copy.'/'.$gone))->toBeFalse("{$case} s7: {$gone}");
    }

    prunedCommand($case, 's7', $copy, ['sh', '-n', '.githooks/pre-push']);
    prunedCommand($case, 's7', $copy, ['sh', '-n', '.githooks/post-commit']);
}

/**
 * `composer setup` and the other scripts name no command the prune removed.
 * They run on a developer's machine, so the list is the local one: Boost's
 * commands are not registered under `testing`. A unique prefix counts, as it
 * does for artisan (`clear` runs `clear-compiled`).
 */
function expectComposerScriptsRunnable(string $case, string $copy): void
{
    $list = json_decode(prunedCommand($case, 'install', $copy, [PHP_BINARY, 'artisan', 'list', '--format=json'], ['APP_ENV' => 'local']), true, flags: JSON_THROW_ON_ERROR);
    $commands = array_column($list['commands'], 'name');
    preg_match_all('/"@php artisan ([^\s"]+)/', File::get($copy.'/composer.json'), $named);

    $missing = array_filter($named[1], static fn (string $name): bool => ! in_array($name, $commands, true)
        && count(array_filter($commands, static fn (string $command): bool => str_starts_with($command, $name))) !== 1);

    expect($named[1])->not->toBeEmpty("{$case} install: composer.json names no artisan command")
        ->and(array_values($missing))->toBe([], "{$case} install: composer.json names missing commands");
}

/**
 * s5: the smoke tests, on an in-memory database so the copy never shares one.
 */
function expectPrunedSmokeTests(string $case, string $copy): void
{
    $files = [
        'tests/Feature/SignupModeTest.php',
        'tests/Feature/DashboardActivityTest.php',
        'tests/Feature/OrganizationRoleTest.php',
        'tests/Feature/ApiCatalogueTest.php',
        'tests/Feature/ApiTokenTest.php',
        'tests/Feature/Console/DoctorTest.php',
    ];

    // Only with AI alone pruned: billing stays, and its webhooks must still work.
    if ($case === 'no-ai') {
        $webhooks = 'tests/Feature/Billing/StripeWebhookTest.php';

        expect(str_contains(File::get($copy.'/'.$webhooks), "it('signed invoice and checkout session webhooks are accepted'"))
            ->toBeTrue("{$case} s5: {$webhooks} lost the signed webhook test");

        $files[] = $webhooks;
        $files[] = 'tests/Feature/Billing/PricingPageTest.php';
    }

    prunedCommand($case, 's5', $copy, [PHP_BINARY, 'vendor/bin/pest', ...$files, '--compact', '--no-coverage', '--exclude-group=pgvector'], [
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
    ]);
}
