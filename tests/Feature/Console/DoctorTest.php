<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * A healthy machine: bun answers, the types are already current.
 */
function fakeHealthyShell(): void
{
    Process::fake([
        'which bun' => Process::result(),
        '*playwright*' => Process::result(),
        '*typescript:transform' => Process::result(),
        'git status*' => Process::result(output: ''),
    ]);
}

/**
 * Swap in a documentation worklist for the duration of one assertion. The real
 * file is generated and git-ignored, but it belongs to whoever ran `wiki:audit`
 * last, so it goes back exactly as it was.
 */
function withAudit(?string $json, Closure $assert): void
{
    withWikiWorklistLock(function () use ($json, $assert): void {
        $path = base_path('wiki/_meta/audit.json');
        $original = is_file($path) ? (string) file_get_contents($path) : null;

        try {
            $json === null ? File::delete($path) : file_put_contents($path, $json);

            $assert();
        } finally {
            $original === null ? File::delete($path) : file_put_contents($path, $original);
        }
    });
}

beforeEach(function (): void {
    fakeHealthyShell();
    // A red pruned-tree run on this machine must not decide the other tests.
    config()->set('doctor.repository_root', sys_get_temp_dir().'/doctor-no-repository');
});

it('passes every check on a working machine', function (): void {
    test()->artisan('app:doctor')
        ->assertExitCode(0)
        ->expectsOutputToContain('This machine is ready.');
})->skip(
    ! extension_loaded('xdebug') && ! extension_loaded('pcov'),
    'The coverage driver check fails without one loaded, which is the point of it.',
);

it('emits valid JSON', function (): void {
    Artisan::call('app:doctor', ['--json' => true]);

    $decoded = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($decoded['checks'])->toHaveCount(21)
        ->and($decoded['checks'][0])->toHaveKeys(['name', 'ok', 'fix']);

    // Everything but the coverage driver, which depends on how PHP was invoked.
    $others = collect($decoded['checks'])->reject(fn (array $check): bool => $check['name'] === 'Coverage driver');

    expect($others->every(fn (array $check): bool => $check['ok']))->toBeTrue();
});

it('runs the same six health checks the endpoint does, one line each', function (): void {
    Artisan::call('app:doctor', ['--json' => true]);

    $health = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks'])
        ->filter(fn (array $check): bool => str_starts_with($check['name'], 'Health: '));

    expect($health)->toHaveCount(6);

    foreach (['database', 'cache', 'queue', 'disk', 'debug-mode'] as $name) {
        expect($health->firstWhere('name', sprintf('Health: %s (ok)', $name)))->not->toBeNull();
    }

    // Degraded is visible but does not fail the doctor: the scheduler has
    // never written a heartbeat into the test's array cache.
    $schedule = $health->firstWhere('name', 'Health: schedule (degraded)');

    expect($schedule)->not->toBeNull()
        ->and($schedule['ok'])->toBeTrue();
});

it('fails when a health check fails hard', function (): void {
    config()->set('cache.default', 'bogus');

    expect(Artisan::call('app:doctor', ['--json' => true]))->toBe(1);

    $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks'])
        ->keyBy('name');

    expect($checks['Health: cache (failed)']['ok'])->toBeFalse()
        ->and($checks['Health: cache (failed)']['fix'])->toContain('CACHE_STORE');
});

it('fails when the files a checkout needs are missing', function (): void {
    $files = Mockery::mock(Filesystem::class);
    $files->shouldReceive('get')->andReturn(file_get_contents(base_path('composer.json')));
    $files->shouldReceive('exists')->andReturnFalse();
    $files->shouldReceive('isDirectory')->andReturnFalse();

    $this->instance(Filesystem::class, $files);

    expect(Artisan::call('app:doctor', ['--json' => true]))->toBe(1);

    $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks'])
        ->keyBy('name');

    expect($checks['.env file']['ok'])->toBeFalse()
        ->and($checks['node_modules']['fix'])->toBe('bun install')
        ->and($checks['Vite manifest']['ok'])->toBeFalse();
});

it('fails when the database cannot be reached', function (): void {
    // A connection that cannot open, left out of the way of the transaction
    // this test is already running in.
    $default = config('database.default');

    config([
        'database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/directory/database.sqlite'],
        'database.default' => 'broken',
    ]);

    expect(Artisan::call('app:doctor', ['--json' => true]))->toBe(1);

    $output = Artisan::output();
    config(['database.default' => $default]);

    $checks = collect(json_decode($output, true, flags: JSON_THROW_ON_ERROR)['checks'])->keyBy('name');

    expect($checks['Database connection (sqlite)']['ok'])->toBeFalse()
        ->and($checks['Database connection (sqlite)']['fix'])->toContain('CREATE DATABASE')
        // Nothing can be said about migrations without a database either.
        ->and($checks['Migrations']['ok'])->toBeFalse();
});

it('fails when a migration has not run', function (): void {
    DB::table('migrations')->orderByDesc('id')->limit(1)->delete();

    expect(Artisan::call('app:doctor', ['--json' => true]))->toBe(1);

    $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks'])
        ->keyBy('name');

    expect($checks['Migrations']['ok'])->toBeFalse()
        ->and($checks['Migrations']['fix'])->toBe('php artisan migrate');
});

it('fails when bun is not installed', function (): void {
    Process::fake([
        'which bun' => Process::result(exitCode: 1),
        '*typescript:transform' => Process::result(),
        'git status*' => Process::result(output: ''),
    ]);

    $this->artisan('app:doctor')
        ->assertExitCode(1)
        ->expectsOutputToContain('bun on PATH')
        ->expectsOutputToContain('check(s) failed.');
});

it('fails when the browser-test Chromium is not installed', function (): void {
    Process::fake([
        'which bun' => Process::result(),
        '*playwright*' => Process::result(exitCode: 1),
        '*typescript:transform' => Process::result(),
        'git status*' => Process::result(output: ''),
    ]);

    expect(Artisan::call('app:doctor', ['--json' => true]))->toBe(1);

    $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks'])
        ->keyBy('name');

    expect($checks['Browser-test Chromium']['ok'])->toBeFalse()
        ->and($checks['Browser-test Chromium']['fix'])->toBe('bunx playwright install chromium');
});

it('fails when the generated TypeScript is stale', function (): void {
    Process::fake([
        'which bun' => Process::result(),
        '*typescript:transform' => Process::result(),
        'git status*' => Process::result(output: ' M resources/js/types/generated.d.ts'),
    ]);

    expect(Artisan::call('app:doctor', ['--json' => true]))->toBe(1);

    $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks'])
        ->keyBy('name');

    expect($checks['Generated TypeScript']['ok'])->toBeFalse();
});

it('reports whether the database has pgvector installed', function (): void {
    Artisan::call('app:doctor', ['--json' => true]);

    $optional = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['optional'])
        ->keyBy('name');

    expect($optional['pgvector extension'])->toHaveKeys(['name', 'set', 'disables'])
        ->and($optional['pgvector extension']['disables'])->toBe('vector search is unavailable');
});

it('says which half of rag retrieval is missing, and reports it on when neither is', function (): void {
    config()->set('ai.providers.openai.key', '');
    config()->set('ai.default_for_embeddings', 'openai');

    Artisan::call('app:doctor', ['--json' => true]);

    $off = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['optional'])
        ->keyBy('name')['AI retrieval (RAG)'];

    expect($off['set'])->toBeFalse()
        ->and($off['disables'])->toContain('no embedding provider is configured');

    config()->set('ai.providers.openai.key', 'fake-key-for-tests');

    Artisan::call('app:doctor', ['--json' => true]);

    $on = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['optional'])
        ->keyBy('name')['AI retrieval (RAG)'];

    expect($on['set'])->toBeTrue();
})->group('pgvector');

it('reports a missing third-party credential as off rather than failed', function (): void {
    config()->set('services.google.client_id', '');
    config()->set('services.github.client_id', '');
    config()->set('services.microsoft.client_id', '');

    Artisan::call('app:doctor', ['--json' => true]);

    $optional = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['optional'])
        ->keyBy('name');

    expect($optional['Social login']['set'])->toBeFalse()
        ->and($optional['Social login']['disables'])->toBe('the provider buttons stay hidden');
});

it('reports a configured third-party credential as set', function (): void {
    config()->set('services.google.client_id', 'a-client-id');

    Artisan::call('app:doctor', ['--json' => true]);

    $optional = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['optional'])
        ->keyBy('name');

    expect($optional['Social login']['set'])->toBeTrue();
});

it('points at /document when documentation work is outstanding', function (): void {
    withAudit(
        json_encode(['stale' => [['page' => 'a'], ['page' => 'b']], 'undocumented' => [['path' => 'c']], 'orphaned' => []]),
        function (): void {
            Artisan::call('app:doctor');

            expect(Artisan::output())->toContain('2 pages stale, 1 files undocumented');
        },
    );
});

it('says nothing about documentation when there is none to do', function (): void {
    withAudit(
        json_encode(['stale' => [], 'undocumented' => [], 'orphaned' => []]),
        function (): void {
            Artisan::call('app:doctor');

            expect(Artisan::output())->not->toContain('run /document');
        },
    );
});

it('says nothing about documentation when the worklist has never been generated', function (): void {
    withAudit(null, function (): void {
        Artisan::call('app:doctor');

        expect(Artisan::output())->not->toContain('run /document');
    });
});

it('treats an unreadable worklist as no work rather than crashing', function (): void {
    withAudit('not json', function (): void {
        Artisan::call('app:doctor');

        expect(Artisan::output())->not->toContain('run /document');
    });
});

/**
 * Zero keys is a reported state, never a failed check — a machine without an AI
 * account still runs, tests and builds the application.
 */
it('never fails a check over a missing AI provider key', function (): void {
    Artisan::call('app:doctor', ['--json' => true]);

    /** @var array{checks: list<array{name: string, ok: bool}>, optional: list<array{name: string, set: bool}>} $report */
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    $failed = array_column(array_filter($report['checks'], static fn (array $check): bool => ! $check['ok']), 'name');
    $reported = array_column(array_filter($report['optional'], static fn (array $entry): bool => str_starts_with($entry['name'], 'AI ')), 'set');

    expect($failed)->not->toContain('AI providers')
        // Retrieval, providers and the live gateway are off without a key.
        // Quotas and pricing are configured either way.
        ->and($reported)->toBe([false, false, false, true, true]);
});

it('reports the quotas an AI request is measured against', function (): void {
    Artisan::call('app:doctor');

    expect(Artisan::output())->toContain('AI quotas (60/user/hour, 2000/org/day, $50.00/org/month)');
});

/**
 * A configured model nobody has priced bills at the fallback ceiling, so spend
 * is overstated and nothing ever says why. Doctor says it out loud.
 */
it('warns about a configured model with no pricing', function (): void {
    config()->set('ai.tiers.smart.model', 'claude-opus-nobody-priced');

    Artisan::call('app:doctor', ['--json' => true]);

    /** @var array{optional: list<array{name: string, set: bool, disables: string}>} $report */
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    $pricing = collect($report['optional'])->firstOrFail(fn (array $entry): bool => str_starts_with($entry['name'], 'AI pricing'));

    expect($pricing['set'])->toBeFalse()
        ->and($pricing['name'])->toContain('claude-opus-nobody-priced (smart)')
        ->and($pricing['disables'])->toContain('pricing_fallback');
});

it('says nothing about pricing when every configured model has a price', function (): void {
    Artisan::call('app:doctor', ['--json' => true]);

    /** @var array{optional: list<array{name: string, set: bool}>} $report */
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    $pricing = collect($report['optional'])->firstOrFail(fn (array $entry): bool => str_starts_with($entry['name'], 'AI pricing'));

    expect($pricing)->toBe(['name' => 'AI pricing', 'set' => true, 'disables' => $pricing['disables']]);
});

it('leaves a tier with no model out of the pricing check', function (): void {
    config()->set('ai.tiers.smart.model');

    Artisan::call('app:doctor', ['--json' => true]);

    /** @var array{optional: list<array{name: string, set: bool}>} $report */
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    $pricing = collect($report['optional'])->firstOrFail(fn (array $entry): bool => str_starts_with($entry['name'], 'AI pricing'));

    expect($pricing['name'])->toBe('AI pricing')
        ->and($pricing['set'])->toBeTrue();
});

it('reports the AI providers by name and the gateway, never a key value', function (): void {
    // Built rather than written out, so the repository never carries a string
    // shaped like a provider key, and asserted whole rather than by prefix.
    $key = Str::random(48);

    config()->set('ai.providers.anthropic.key', $key);

    Artisan::call('app:doctor', ['--json' => true]);

    $output = Artisan::output();

    expect($output)->toContain('AI providers: anthropic')
        ->and($output)->toContain('AI live gateway (default tier: cheap)')
        ->and($output)->not->toContain($key)
        ->and($output)->not->toContain(mb_substr($key, 0, 6));
});

/**
 * An older patch still boots, so it is reported as off and never moves the exit code.
 */
it('warns about a PHP patch older than the floor without failing', function (string $version, bool $set): void {
    config()->set('doctor.php_version', $version);

    $exitCode = Artisan::call('app:doctor', ['--json' => true]);

    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    $patch = collect($report['optional'])->firstWhere('name', 'PHP patch level');

    expect($patch['set'])->toBe($set)
        ->and($report['ok'])->toBe($exitCode === 0);

    if (! $set) {
        expect($patch['disables'])->toContain('8.5.12')->toContain('2026-10-21');
    }
})->with([
    'older patch' => ['8.5.11', false],
    'the floor' => ['8.5.12', true],
    'a newer minor' => ['8.6.0', true],
]);

it('does not let an old PHP patch fail the doctor', function (): void {
    $baseline = Artisan::call('app:doctor', ['--json' => true]);

    config()->set('doctor.php_version', '8.5.0');

    expect(Artisan::call('app:doctor', ['--json' => true]))->toBe($baseline);
});

it('warns when session upload progress is enabled and tells the operator to turn it off', function (string $value, bool $set): void {
    config()->set('doctor.session_upload_progress', $value);

    Artisan::call('app:doctor', ['--json' => true]);

    $entry = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['optional'])
        ->firstWhere('name', 'Session upload progress off');

    expect($entry['set'])->toBe($set)
        ->and($entry['disables'])->toContain('session.upload_progress.enabled = Off')->toContain('php.ini');
})->with([
    'on' => ['On', false],
    'one' => ['1', false],
    'off' => ['Off', true],
    'empty' => ['', true],
]);

it('reads the real runtime when nothing stands in for it', function (): void {
    Artisan::call('app:doctor', ['--json' => true]);

    $names = array_column(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['optional'], 'name');

    expect($names)->toContain('PHP patch level')->toContain('Session upload progress off');
});

it('doctor reports a failed prune check', function (bool $linkedWorktree): void {
    $root = sys_get_temp_dir().'/doctor-prune-'.uniqid();
    $gitDirectory = $linkedWorktree ? $root.'/worktrees/ni' : $root.'/.git';

    File::ensureDirectoryExists($gitDirectory);

    if ($linkedWorktree) {
        File::put($root.'/.git', "gitdir: worktrees/ni\n");
    }

    config()->set('doctor.repository_root', $root);

    try {
        Artisan::call('app:doctor', ['--json' => true]);

        expect(Artisan::output())->not->toContain('Pruned-tree run');

        File::put($gitDirectory.'/prune-check.failed', '');

        expect(Artisan::call('app:doctor', ['--json' => true]))->toBe(1);

        $check = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks'])
            ->firstWhere('name', 'Pruned-tree run');

        expect($check['ok'])->toBeFalse()
            ->and($check['fix'])->toContain($gitDirectory.'/prune-check.log');
    } finally {
        File::deleteDirectory($root);
    }
})->with([
    'a checkout' => [false],
    'a linked worktree' => [true],
]);
