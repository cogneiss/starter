<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Points the application at a scratch checkout carrying the fresh-install
 * marker, so the command can really delete things without touching this repo.
 */
function freshInstall(): string
{
    $root = sys_get_temp_dir().'/install-command-'.uniqid();

    File::ensureDirectoryExists($root.'/app/Layer');
    File::put($root.'/app/Layer/One.php', 'one');
    File::put($root.'/self.txt', 'self');
    File::put($root.'/billing.txt', 'billing');
    File::put($root.'/.starter-fresh', '');
    File::put($root.'/.env.example', "ORGANIZATIONS_RESOLVER=session\n");

    config(['install' => [
        'marker' => '.starter-fresh',
        'layers' => [
            'ai' => ['delete' => ['app/Layer'], 'composer' => ['laravel/ai']],
            'billing' => ['delete' => ['billing.txt'], 'composer' => ['laravel/cashier']],
            'self' => ['delete' => ['self.txt']],
        ],
    ]]);

    app()->setBasePath($root);

    return $root;
}

afterEach(function (): void {
    app()->setBasePath(dirname(__DIR__, 3));
});

it('refuses to run against a checkout without the fresh-install marker', function (): void {
    $this->artisan('starter:install', ['--no-ai' => true])
        ->expectsOutputToContain('Not a fresh install')
        ->assertFailed();

    expect(is_dir(base_path('app/Ai')))->toBeTrue();
});

it('rejects an unknown tenancy mode', function (): void {
    $this->artisan('starter:install', ['--force' => true, '--tenancy' => 'galaxy'])
        ->expectsOutputToContain('--tenancy must be one of')
        ->assertFailed();
});

it('lists the steps of a dry run and changes nothing', function (): void {
    $root = freshInstall();

    $this->artisan('starter:install', ['--no-ai' => true, '--dry-run' => true, '--no-interaction' => true])
        ->expectsOutputToContain('[dry-run] delete app/Layer')
        ->assertSuccessful();

    expect(is_dir($root.'/app/Layer'))->toBeTrue()->and(is_file($root.'/.starter-fresh'))->toBeTrue();

    File::deleteDirectory($root);
});

it('keeps every layer by default and still removes itself and the marker', function (): void {
    $root = freshInstall();
    Process::fake();

    $this->artisan('starter:install', ['--no-interaction' => true])->assertSuccessful();

    Process::assertNothingRan();

    expect(is_dir($root.'/app/Layer'))->toBeTrue()
        ->and(is_file($root.'/self.txt'))->toBeFalse()
        ->and(is_file($root.'/.starter-fresh'))->toBeFalse()
        ->and(File::get($root.'/.env.example'))->toContain('ORGANIZATIONS_RESOLVER=session');

    File::deleteDirectory($root);
});

it('removes the AI layer, sets the resolver and drops its package through composer', function (): void {
    $root = freshInstall();
    Process::fake();

    $this->artisan('starter:install', ['--no-ai' => true, '--tenancy' => 'single', '--no-interaction' => true])->assertSuccessful();

    expect(is_dir($root.'/app/Layer'))->toBeFalse()
        ->and(File::get($root.'/.env.example'))->toContain('ORGANIZATIONS_RESOLVER=single');

    Process::assertRan(fn ($process): bool => $process->command === ['composer', 'remove', 'laravel/ai', '--no-interaction']);

    File::deleteDirectory($root);
});

it('asks about the layers when it is interactive', function (): void {
    $root = freshInstall();
    Process::fake();

    $this->artisan('starter:install', ['--skip-composer' => true])
        ->expectsChoice('How do organizations resolve?', 'subdomain', ['session', 'subdomain', 'single'])
        ->expectsConfirmation('Keep the AI layer?', 'no')
        ->expectsConfirmation('Keep billing (Stripe)?', 'yes')
        ->assertSuccessful();

    expect(is_dir($root.'/app/Layer'))->toBeFalse()
        ->and(File::get($root.'/.env.example'))->toContain('ORGANIZATIONS_RESOLVER=subdomain');

    File::deleteDirectory($root);
});

it('layers apply in the order ai, billing, self', function (): void {
    $root = freshInstall();
    Process::fake();

    $this->withoutMockingConsoleOutput();
    // Options given backwards: the order is the command's, not the caller's.
    Artisan::call('starter:install', ['--no-billing' => true, '--no-ai' => true, '--skip-composer' => true, '--no-interaction' => true]);
    $output = Artisan::output();

    $positions = array_map(fn (string $path): int|false => mb_strpos($output, "delete {$path}"), ['app/Layer', 'billing.txt', 'self.txt']);
    $sorted = $positions;
    sort($sorted);

    expect($positions)->not->toContain(false)->toBe($sorted)
        ->and(is_dir($root.'/app/Layer'))->toBeFalse()
        ->and(is_file($root.'/billing.txt'))->toBeFalse();

    File::deleteDirectory($root);
});

it('a non-interactive install keeps billing', function (): void {
    $root = freshInstall();
    Process::fake();

    $this->artisan('starter:install', ['--no-ai' => true, '--no-interaction' => true])->assertSuccessful();

    expect(is_file($root.'/billing.txt'))->toBeTrue();
    Process::assertNotRan(fn ($process): bool => in_array('laravel/cashier', $process->command, true));

    File::deleteDirectory($root);
});

it('no-billing removes the cashier package', function (): void {
    $root = freshInstall();
    Process::fake();

    $this->artisan('starter:install', ['--no-billing' => true, '--no-interaction' => true])->assertSuccessful();

    expect(is_file($root.'/billing.txt'))->toBeFalse()->and(is_dir($root.'/app/Layer'))->toBeTrue();
    Process::assertRan(fn ($process): bool => $process->command === ['composer', 'remove', 'laravel/cashier', '--no-interaction']);

    File::deleteDirectory($root);
});

it('regenerates the types after a prune and says how to when that fails', function (int $exitCode, bool $hinted): void {
    $root = freshInstall();
    Process::fake(['*typescript:transform*' => Process::result(exitCode: $exitCode), '*' => Process::result()]);

    $this->withoutMockingConsoleOutput();
    $status = Artisan::call('starter:install', ['--no-ai' => true, '--no-interaction' => true]);

    expect($status)->toBe(0)
        ->and(str_contains(Artisan::output(), 'php artisan typescript:transform'))->toBe($hinted);
    Process::assertRan(fn ($process): bool => $process->command === [PHP_BINARY, 'artisan', 'typescript:transform']);

    File::deleteDirectory($root);
})->with([
    'it works' => [0, false],
    'it fails' => [1, true],
]);
