<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\PHPStan\CognitiveComplexity\Analyzer;
use Tests\PHPStan\CognitiveComplexity\Configuration;
use Tests\PHPStan\CognitiveComplexity\LimitResolver;
use Tests\PHPStan\CognitiveComplexity\Reporter;

const COGNITIVE_REPORT_SCRIPT = 'tests/PHPStan/CognitiveComplexity/bin/report.php';

/**
 * A scratch directory holding two plain PHP files: one function scoring 3, one
 * method scoring 1 under a class that raises nothing.
 */
function cognitiveScratch(): string
{
    $directory = cognitiveTempDirectory();
    file_put_contents($directory.'/a.php', "<?php\nnamespace Scratch;\nfunction busy(\$x) {\n    if (\$x) {\n        if (\$x > 1) {\n        }\n    }\n}\n");
    file_put_contents($directory.'/b.php', "<?php\nnamespace Scratch;\nclass Quiet\n{\n    public function one(\$x)\n    {\n        return \$x ? 1 : 0;\n    }\n}\n");
    file_put_contents($directory.'/broken.php', '<?php function (');

    return $directory;
}

/**
 * Every directory a test creates is removed in afterEach.
 *
 * @return list<string>
 */
function &cognitiveTempDirectories(): array
{
    static $directories = [];

    return $directories;
}

function cognitiveTempDirectory(): string
{
    $directory = sys_get_temp_dir().'/cognitive-report-'.bin2hex(random_bytes(4));
    mkdir($directory);
    $directories = &cognitiveTempDirectories();
    $directories[] = $directory;

    return $directory;
}

function cognitiveRemoveTempDirectories(): void
{
    $directories = &cognitiveTempDirectories();

    foreach ($directories as $directory) {
        File::deleteDirectory($directory);
    }

    $directories = [];
}

afterEach(function (): void {
    cognitiveRemoveTempDirectories();
});

function cognitiveReporter(): Reporter
{
    return new Reporter(new Analyzer, new Configuration(15, 50), new LimitResolver, '/'.'nowhere');
}

it('ranks functions and methods by score, then file and line, and honours the count', function (): void {
    $scratch = cognitiveScratch();

    $entries = cognitiveReporter()->top([$scratch], 5);

    expect(array_column($entries, 'symbol'))->toBe(['Scratch\busy()', 'Scratch\Quiet::one()'])
        ->and(array_column($entries, 'score'))->toBe([3, 1])
        ->and(array_column($entries, 'limit'))->toBe([15, 15])
        ->and(array_column($entries, 'line'))->toBe([3, 5])
        ->and(cognitiveReporter()->top([$scratch], 1))->toHaveCount(1)
        ->and(cognitiveReporter()->top([$scratch.'/b.php'], 0))->toBe([]);
});

it('prints one line per entry with the score, the limit and file:line', function (): void {
    $scratch = cognitiveScratch();

    expect(cognitiveReporter()->text(cognitiveReporter()->top([$scratch.'/a.php'], 1)))
        ->toBe(sprintf("   3  (limit 15)  %s/a.php:3  Scratch\\busy()\n", $scratch));
});

it('runs from composer as a plain report: ordered, limit from phpstan-strict.neon, exit 0', function (): void {
    $scratch = cognitiveScratch();

    $process = new SymfonyProcess([PHP_BINARY, COGNITIVE_REPORT_SCRIPT, '--top=1', $scratch], base_path(), ['XDEBUG_MODE' => 'off']);
    $process->run();

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toContain('(limit 15)')->toContain('Scratch\busy()')
        ->and(mb_substr_count($process->getOutput(), "\n"))->toBe(1);
});

it('prints JSON with --json', function (): void {
    $scratch = cognitiveScratch();

    $process = new SymfonyProcess([PHP_BINARY, COGNITIVE_REPORT_SCRIPT, '--json', '--top=2', $scratch], base_path(), ['XDEBUG_MODE' => 'off']);
    $process->run();

    /** @var list<array{symbol: string, score: int, limit: int}> $decoded */
    $decoded = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    expect($process->getExitCode())->toBe(0)
        ->and(array_column($decoded, 'score'))->toBe([3, 1])
        ->and($decoded[0])->toMatchArray(['symbol' => 'Scratch\busy()', 'limit' => 15]);
});

it('defaults to app/ and exits 0 even when asked for nothing', function (): void {
    $process = new SymfonyProcess([PHP_BINARY, COGNITIVE_REPORT_SCRIPT, '--top=3'], base_path(), ['XDEBUG_MODE' => 'off']);
    $process->run();

    expect($process->getExitCode())->toBe(0)
        ->and(mb_substr_count($process->getOutput(), "\n"))->toBe(3)
        ->and($process->getOutput())->toContain('app/');
});

it('labels each method with the class it sits in, also after an anonymous class', function (): void {
    $directory = cognitiveTempDirectory();
    file_put_contents($directory.'/outer.php', <<<'PHP'
        <?php
        namespace Scratch;
        class Outer
        {
            public function make()
            {
                return new class {
                    public function inner($x)
                    {
                        if ($x) {
                        }
                    }
                };
            }

            public function after($x)
            {
                if ($x) {
                    if ($x > 1) {
                    }
                }
            }
        }
        PHP);

    $symbols = array_column(cognitiveReporter()->top([$directory], 10), 'score', 'symbol');

    expect($symbols)->toBe(['Scratch\Outer::after()' => 3, 'Scratch\Outer::make()' => 1, 'class@anonymous::inner()' => 1]);
});

it('cleans up its scratch directories', function (): void {
    $directory = cognitiveScratch();
    expect(is_dir($directory))->toBeTrue();

    cognitiveRemoveTempDirectories();

    expect(is_dir($directory))->toBeFalse();
});

it('prints the usage to stderr and exits 2 on a bad argument', function (string $argument): void {
    $process = new SymfonyProcess([PHP_BINARY, COGNITIVE_REPORT_SCRIPT, $argument], base_path(), ['XDEBUG_MODE' => 'off']);
    $process->run();

    expect($process->getExitCode())->toBe(2)
        ->and($process->getErrorOutput())->toContain('Usage: composer complexity:report')
        ->and($process->getOutput())->toBe('');
})->with(['an unknown flag' => '--bogus', 'top without a value' => '--top', 'a non-numeric top' => '--top=many', 'a negative top' => '--top=-1', 'a missing path' => '/no/such/path']);
