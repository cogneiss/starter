<?php

declare(strict_types=1);

use Tests\PHPStan\CognitiveComplexity\Configuration;

it('uses the defaults when no path matches', function (): void {
    $configuration = new Configuration(15, 50, [['path' => 'tests/*', 'function' => 25, 'class' => 80]], '/repo');

    expect($configuration->functionLimit('/repo/app/Foo.php'))->toBe(15)
        ->and($configuration->classLimit('/repo/app/Foo.php'))->toBe(50);
});

it('applies the first matching path, from an absolute or a relative file', function (): void {
    $configuration = new Configuration(15, 50, [
        ['path' => 'tests/Unit/*', 'function' => 20],
        ['path' => 'tests/*', 'function' => 25, 'class' => 80],
    ], '/repo');

    expect($configuration->functionLimit('/repo/tests/Unit/FooTest.php'))->toBe(20)
        ->and($configuration->functionLimit('/repo/tests/Feature.php'))->toBe(25)
        ->and($configuration->functionLimit('tests/Feature.php'))->toBe(25)
        ->and($configuration->classLimit('/repo/tests/Feature.php'))->toBe(80);
});

it('keeps * inside one directory', function (): void {
    $configuration = new Configuration(15, 50, [['path' => 'tests/*', 'function' => 25]], '/repo');

    expect($configuration->functionLimit('/repo/tests/Unit/FooTest.php'))->toBe(15);
});

it('rejects a pattern that starts with a wildcard, since it would reach app/', function (): void {
    new Configuration(15, 50, [['path' => '*/Foo.php', 'function' => 99]]);
})->throws(InvalidArgumentException::class, 'starts with "*"');

it('leaves the other limit at its default when the first match sets only one', function (): void {
    $configuration = new Configuration(15, 50, [
        ['path' => 'tests/Unit/*', 'function' => 20],
        ['path' => 'tests/*', 'class' => 80],
    ], '/repo');

    expect($configuration->classLimit('/repo/tests/Unit/FooTest.php'))->toBe(50)
        ->and($configuration->functionLimit('/repo/tests/Unit/FooTest.php'))->toBe(20);
});

it('builds from the neon parameters', function (): void {
    $configuration = Configuration::fromParameters(
        ['function' => 9, 'class' => 40, 'paths' => [['path' => 'db/*', 'function' => 30]]],
        '/repo/',
    );

    expect($configuration->functionLimit('/repo/db/seed.php'))->toBe(30)
        ->and($configuration->functionLimit('/repo/app/seed.php'))->toBe(9);
});
