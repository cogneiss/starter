<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * Write a plan file under storage and return its path. The script is run as a
 * real process: it is plain PHP outside the app, so there is nothing to fake.
 */
function statusPlan(string $name, string $json): string
{
    $root = storage_path('framework/testing/recheck-status-'.$name);

    File::deleteDirectory($root);
    File::ensureDirectoryExists($root);
    file_put_contents($root.'/plan.status.json', $json);

    return $root.'/plan.status.json';
}

function recheck(string $file, string ...$options): SymfonyProcess
{
    $process = new SymfonyProcess([PHP_BINARY, base_path('bin/recheck-status'), ...$options, $file]);
    $process->run();

    return $process;
}

it('records each phase from its exit code and fails when a passing phase stops holding', function (): void {
    $file = statusPlan('mixed', <<<'JSON'
    {
        "plan": "fixture",
        "follows": ["todo/other.status.json"],
        "phases": [
            { "id": 1, "name": "still holds", "status": "passing", "command": "true" },
            { "id": 2, "name": "broke", "status": "passing", "command": "echo boom && false" },
            { "id": 3, "name": "got fixed", "status": "failing", "command": "true" },
            { "id": 4, "name": "known gap", "status": "failing", "command": "false" }
        ]
    }

    JSON);

    $process = recheck($file);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('plan #2 broke', 'boom')
        ->and($process->getOutput())->toContain("Now passing:\n  plan #3 got fixed")
        ->and((string) file_get_contents($file))->toBe(<<<'JSON'
        {
            "plan": "fixture",
            "follows": ["todo/other.status.json"],
            "phases": [
                { "id": 1, "name": "still holds", "status": "passing", "command": "true" },
                { "id": 2, "name": "broke", "status": "failing", "command": "echo boom && false" },
                { "id": 3, "name": "got fixed", "status": "passing", "command": "true" },
                { "id": 4, "name": "known gap", "status": "failing", "command": "false" }
            ]
        }

        JSON);
});

it('exits 0 and leaves the file alone when every recorded status still holds', function (): void {
    $json = <<<'JSON'
    {
      "phases": [
        { "id": 1, "name": "holds", "status": "passing", "command": "true" },
        { "id": 2, "name": "known gap", "status": "failing", "command": "false" }
      ]
    }

    JSON;
    $file = statusPlan('steady', $json);

    $process = recheck($file);

    expect($process->getExitCode())->toBe(0)
        ->and((string) file_get_contents($file))->toBe($json);
});

it('refuses a plan whose status is not passing or failing', function (): void {
    $file = statusPlan('partial', <<<'JSON'
    {
      "phases": [
        { "id": 1, "name": "half done", "status": "in_progress", "command": "true" }
      ]
    }

    JSON);

    $process = recheck($file);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('needs exactly one "status"');
});

it('re-runs only the phases --only names and leaves the others as recorded', function (): void {
    $file = statusPlan('only', <<<'JSON'
    {
      "phases": [
        { "id": "A1", "name": "not run", "status": "passing", "command": "false" },
        { "id": "F1", "name": "got fixed", "status": "failing", "command": "true" },
        { "id": 3, "name": "broke", "status": "passing", "command": "false" }
      ]
    }

    JSON);

    $process = recheck($file, '--only=F1,3');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toContain('plan #F1 got fixed ... passing', '1 passing, 1 failing.')->not->toContain('not run')
        ->and($process->getErrorOutput())->toContain('plan #3 broke')
        ->and((string) file_get_contents($file))->toBe(<<<'JSON'
        {
          "phases": [
            { "id": "A1", "name": "not run", "status": "passing", "command": "false" },
            { "id": "F1", "name": "got fixed", "status": "passing", "command": "true" },
            { "id": 3, "name": "broke", "status": "failing", "command": "false" }
          ]
        }

        JSON);
});

it('exits 2 when --only names an id no plan has', function (): void {
    $json = <<<'JSON'
    {
      "phases": [
        { "id": "A1", "name": "holds", "status": "passing", "command": "true" }
      ]
    }

    JSON;

    $file = statusPlan('only-missing', $json);
    $process = recheck($file, '--only=A1,Z9');

    expect($process->getExitCode())->toBe(2)
        ->and($process->getErrorOutput())->toContain('No phase with id: Z9')
        ->and((string) file_get_contents($file))->toBe($json);
});

it('refuses arguments it cannot act on before running any phase', function (string $option, string $message): void {
    $json = <<<'JSON'
    {
      "phases": [
        { "id": "A1", "name": "would flip", "status": "passing", "command": "false" }
      ]
    }

    JSON;

    $file = statusPlan('refused', $json);
    $process = recheck($file, $option);

    expect($process->getExitCode())->toBe(2)
        ->and($process->getErrorOutput())->toContain($message)
        ->and((string) file_get_contents($file))->toBe($json);
})->with([
    'no id' => ['--only=', 'needs at least one phase id'],
    'only separators' => ['--only=, ', 'needs at least one phase id'],
    'an unknown option' => ['--onyl=A1', 'Unknown option --onyl=A1'],
]);

it('refuses --only without a status file, since plans share ids', function (): void {
    $process = new SymfonyProcess([PHP_BINARY, base_path('bin/recheck-status'), '--only=1']);
    $process->run();

    expect($process->getExitCode())->toBe(2)
        ->and($process->getErrorOutput())->toContain('--only needs the status file');
});
