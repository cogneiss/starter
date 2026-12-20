<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\PHPStan\CognitiveComplexity\Analyzer;
use Tests\PHPStan\CognitiveComplexity\Contributor;

const COGNITIVE_FIXTURES = __DIR__.'/../../Fixtures/CognitiveComplexity';

/**
 * @return list<Node>
 */
function cognitiveParse(string $file): array
{
    return new ParserFactory()->createForHostVersion()->parse((string) file_get_contents($file)) ?? [];
}

function cognitiveFirstFunction(string $file): ClassMethod|Function_
{
    $found = new NodeFinder()->findFirst(
        cognitiveParse($file),
        static fn (Node $node): bool => $node instanceof ClassMethod || $node instanceof Function_,
    );

    return $found instanceof ClassMethod || $found instanceof Function_ ? $found : throw new RuntimeException("No function in {$file}");
}

dataset('cognitive complexity fixtures', function (): Generator {
    foreach (glob(COGNITIVE_FIXTURES.'/Score/*.php.inc') ?: [] as $file) {
        preg_match('/_(\d+)\.php\.inc$/', $file, $matches);

        yield basename($file) => [$file, (int) $matches[1]];
    }
});

it('scores each known fixture', function (string $file, int $expected): void {
    expect(new Analyzer()->score(cognitiveFirstFunction($file))->total)->toBe($expected);
})->with('cognitive complexity fixtures');

it('lists the constructs behind a score, innermost nesting included', function (): void {
    $score = new Analyzer()->score(cognitiveFirstFunction(COGNITIVE_FIXTURES.'/Score/for_7.php.inc'));

    expect(array_map(static fn (Contributor $c): string => $c->describe(), $score->contributors))->toBe([
        'for (line 5, +1)',
        'nested for (line 6, +2)',
        'nested if (line 7, +3)',
        'continue N (line 8, +1)',
    ]);
});

it('names the three biggest contributors, ties going to the earlier line', function (): void {
    $score = new Analyzer()->score(cognitiveFirstFunction(COGNITIVE_FIXTURES.'/Score/else_if_5.php.inc'));

    expect($score->explain())->toBe('Biggest contributors: nested if (line 5, +2), foreach (line 4, +1), elseif (line 6, +1).');
    expect($score->explain(1))->toBe('Biggest contributors: nested if (line 5, +2).');
});

it('keeps a closure inside the score of the function that holds it', function (): void {
    $score = new Analyzer()->score(cognitiveFirstFunction(COGNITIVE_FIXTURES.'/Score/closure_nested_in_loop_4.php.inc'));

    expect($score->total)->toBe(4)
        ->and($score->contributors[1]->describe())->toBe('nested if (line 6, +3)');
});

it('scores a class as the sum of its own methods, by name', function (): void {
    $class = new NodeFinder()->findFirstInstanceOf(cognitiveParse(COGNITIVE_FIXTURES.'/Rules/ManySmallMethods.php.inc'), Class_::class);

    expect($class)->toBeInstanceOf(Class_::class)
        ->and(new Analyzer()->methodScores($class))->toBe(['a' => 3, 'b' => 3, 'c' => 3, 'd' => 3, 'e' => 1]);
});
