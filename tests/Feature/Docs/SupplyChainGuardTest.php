<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process as SymfonyProcess;

/*
 * bin/supply-chain-guard reads the tracked files, or the index with --staged.
 * Every case builds a throwaway git repo in the system temp directory and runs
 * the guard as a process.
 */

beforeEach(function (): void {
    $this->root = realpath(sys_get_temp_dir()).'/supply-chain-guard-'.mb_substr(sha1(base_path().'|'.$this->name().'|'.$this->dataName()), 0, 16);

    File::deleteDirectory($this->root);
    File::ensureDirectoryExists($this->root);
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

/**
 * @return array<string, string|false>
 */
function supplyChainEnv(): array
{
    $env = [];

    foreach (array_keys([...getenv(), ...$_SERVER, ...$_ENV]) as $key) {
        if (is_string($key) && str_starts_with($key, 'GIT_')) {
            $env[$key] = false;
        }
    }

    return [
        ...$env,
        'GIT_CONFIG_GLOBAL' => '/dev/null',
        'GIT_CONFIG_NOSYSTEM' => '1',
        'GIT_CEILING_DIRECTORIES' => (string) realpath(sys_get_temp_dir()),
        'XDEBUG_MODE' => 'off',
    ];
}

function supplyChainGit(string $repo, string ...$args): void
{
    new SymfonyProcess(['git', ...$args], $repo, supplyChainEnv())->mustRun();
}

/**
 * @return array<string, string>
 */
function supplyChainCleanFiles(): array
{
    return [
        '.gitignore' => "vendor\n.env\n",
        '.npmrc' => "ignore-scripts=true\n",
        '.env.example' => "APP_KEY=\n",
        'package.json' => '{"scripts":{"build":"vite build"},"trustedDependencies":[]}',
        'bun.lock' => '"resolved": "https://registry.npmjs.org/a/-/a-1.0.0.tgz"',
        'resources/app.ts' => "export const a = 1;\n",
    ];
}

/**
 * A repo whose index holds $staged over the clean files.
 *
 * @param  array<string, string>  $staged
 */
function supplyChainRepo(string $root, array $staged = []): string
{
    $repo = $root.'/repo';
    File::ensureDirectoryExists($repo);
    supplyChainGit($repo, 'init', '-q', '-b', 'main');

    foreach ([...supplyChainCleanFiles(), ...$staged] as $path => $content) {
        File::ensureDirectoryExists(dirname($repo.'/'.$path));
        file_put_contents($repo.'/'.$path, $content);
    }

    supplyChainGit($repo, 'add', '-A', '-f');

    return $repo;
}

function supplyChainRun(string $repo, string ...$args): SymfonyProcess
{
    $process = new SymfonyProcess([PHP_BINARY, base_path('bin/supply-chain-guard'), ...$args], $repo, supplyChainEnv());
    $process->run();

    return $process;
}

it('passes a clean repo, with .env.example tracked', function (): void {
    $process = supplyChainRun(supplyChainRepo($this->root));

    expect($process->getExitCode())->toBe(0)
        ->and($process->getErrorOutput())->toBe('');
});

it('refuses with the rule and the path and never prints the matching line', function (string $rule, string $path, array $files): void {
    $process = supplyChainRun(supplyChainRepo($this->root, $files));

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain("{$rule} {$path}:")
        ->and($process->getErrorOutput())->not->toContain('SECRETVALUE');
})->with([
    'S1 env file' => ['S1', '.env.production', ['.env.production' => "KEY=SECRETVALUE\n"]],
    'S1 plain env' => ['S1', '.env', ['.env' => "KEY=SECRETVALUE\n"]],
    'S2 no .env line' => ['S2', '.gitignore', ['.gitignore' => "vendor\n.env.local\n"]],
    'S3 eval atob' => ['S3', 'resources/app.ts', ['resources/app.ts' => "eval(atob('SECRETVALUE'));\n"]],
    'S3 buffer' => ['S3', 'a.mjs', ['a.mjs' => "eval(Buffer.from('SECRETVALUE'));\n"]],
    'S3 env decode' => ['S3', 'a.js', ['a.js' => "atob(process.env.SECRETVALUE);\n"]],
    'S4 postinstall' => ['S4', 'package.json', ['package.json' => '{"scripts":{"postinstall":"SECRETVALUE"}}']],
    'S4 prepare' => ['S4', 'package.json', ['package.json' => '{"scripts":{"prepare":"x"}}']],
    'S5 npmrc' => ['S5', '.npmrc', ['.npmrc' => "ignore-scripts=false\n"]],
    'S5 trusted' => ['S5', 'package.json', ['package.json' => '{"trustedDependencies":["esbuild"]}']],
    'S6 foreign host' => ['S6', 'bun.lock', ['bun.lock' => '"resolved": "https://evil.example/a.tgz"']],
]);

it('S5 refuses a repo with no .npmrc and S2 one with no .gitignore', function (): void {
    $repo = supplyChainRepo($this->root);
    supplyChainGit($repo, 'rm', '-q', '-f', '.npmrc', '.gitignore');

    $process = supplyChainRun($repo);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('S5 .npmrc:')
        ->and($process->getErrorOutput())->toContain('S2 .gitignore:');
});

it('--staged judges the index, not the working tree', function (): void {
    $repo = supplyChainRepo($this->root, ['resources/app.ts' => "eval(atob('x'));\n"]);

    file_put_contents($repo.'/resources/app.ts', "export const a = 1;\n");
    file_put_contents($repo.'/untracked.env.js', "eval(atob('x'));\n");

    $staged = supplyChainRun($repo, '--staged');
    $tree = supplyChainRun($repo);

    expect($staged->getExitCode())->toBe(1)
        ->and($staged->getErrorOutput())->toContain('S3 resources/app.ts:')
        ->and($staged->getErrorOutput())->not->toContain('untracked')
        ->and($tree->getExitCode())->toBe(0);
});

it('--staged passes when the bad change is unstaged', function (): void {
    $repo = supplyChainRepo($this->root);

    file_put_contents($repo.'/resources/app.ts', "eval(atob('x'));\n");

    expect(supplyChainRun($repo, '--staged')->getExitCode())->toBe(0);
});

it('reads nothing for a tracked path that is gone from the working tree', function (): void {
    $repo = supplyChainRepo($this->root);
    File::delete($repo.'/resources/app.ts');

    expect(supplyChainRun($repo)->getExitCode())->toBe(0);
});

it('exits 2 on an unknown flag', function (): void {
    $process = supplyChainRun(supplyChainRepo($this->root), '--force');

    expect($process->getExitCode())->toBe(2)
        ->and($process->getErrorOutput())->toContain('usage:');
});

it('exits 2 outside a git repo', function (): void {
    File::ensureDirectoryExists($this->root.'/plain');

    expect(supplyChainRun($this->root.'/plain')->getExitCode())->toBe(2);
});

it('passes the real checkout', function (): void {
    $process = supplyChainRun(base_path());

    expect($process->getErrorOutput())->toBe('')
        ->and($process->getExitCode())->toBe(0);
});

it('is called by the pre-commit hook and the CI secrets job, and the workflow pins the scanner checksum', function (): void {
    expect((string) file_get_contents(base_path('.githooks/pre-commit')))->toContain('bin/supply-chain-guard --staged')
        ->and((string) file_get_contents(base_path('.github/workflows/ci.yml')))->toContain('run: bin/supply-chain-guard')
        ->and((string) file_get_contents(base_path('.github/workflows/supply-chain.yml')))->toContain('sha256sum -c');
});
