<?php

declare(strict_types=1);

use Tests\PHPStan\CognitiveComplexity\Analyzer;
use Tests\PHPStan\CognitiveComplexity\Configuration;
use Tests\PHPStan\CognitiveComplexity\LimitResolver;
use Tests\PHPStan\CognitiveComplexity\Reporter;

/*
 * Usage: composer complexity:report -- [--top=20] [--json] [path ...]
 *
 * Ranks functions and methods by cognitive complexity. It exits 0 whatever it
 * finds: the gate is `composer test:strict`. A bad argument prints the usage to
 * stderr and exits 2.
 *
 * Known limit: the limits are read from phpstan-strict.neon with a regex, so the
 * `class` and `function` keys must stay at that indent and `paths` overrides are
 * not applied. Upgrade path: parse the neon with nette/neon if it is ever required.
 */

$root = dirname(__DIR__, 4);

require $root.'/vendor/autoload.php';

$usage = static function (string $problem): never {
    fwrite(STDERR, $problem."\nUsage: composer complexity:report -- [--top=N] [--json] [path ...]\n");

    exit(2);
};

$top = 20;
$json = false;
$paths = [];

$arguments = is_array($_SERVER['argv'] ?? null) ? array_slice($_SERVER['argv'], 1) : [];

foreach ($arguments as $argument) {
    if (! is_string($argument)) {
        continue;
    }

    if ($argument === '--json') {
        $json = true;
    } elseif (str_starts_with($argument, '--top=')) {
        if (! ctype_digit(mb_substr($argument, 6))) {
            $usage('--top needs a whole number, e.g. --top=10.');
        }

        $top = (int) mb_substr($argument, 6);
    } elseif (str_starts_with($argument, '-')) {
        $usage(sprintf('Unknown option "%s".', $argument));
    } elseif (file_exists($argument)) {
        $paths[] = $argument;
    } else {
        $usage(sprintf('No such path "%s".', $argument));
    }
}

$neon = (string) file_get_contents($root.'/phpstan-strict.neon');
preg_match('/cognitive_complexity:(.*)/s', $neon, $block);
preg_match('/^ {8}function:\s*(\d+)/m', $block[1] ?? '', $function);
preg_match('/^ {8}class:\s*(\d+)/m', $block[1] ?? '', $class);

$reporter = new Reporter(
    new Analyzer,
    new Configuration(functionLimit: (int) ($function[1] ?? 9), classLimit: (int) ($class[1] ?? 40)),
    new LimitResolver,
    $root,
);

$entries = $reporter->top($paths === [] ? [$root.'/app'] : $paths, $top);

echo $json ? json_encode($entries, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n" : $reporter->text($entries);
