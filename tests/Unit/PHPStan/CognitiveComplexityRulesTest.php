<?php

declare(strict_types=1);

use Symfony\Component\Process\Process as SymfonyProcess;

const COGNITIVE_RULES = 'tests/Fixtures/CognitiveComplexity/Rules';

/**
 * One real PHPStan run over the fixtures, with limits of 5 per function and 12
 * per class and a looser function limit under Relaxed/. Going through the neon
 * file means the extension's wiring is what is tested, not a hand-built rule.
 *
 * @return array<string, list<array{line: int, identifier: string, message: string}>>
 */
function cognitiveFindings(): array
{
    static $findings = null;

    if ($findings !== null) {
        return $findings;
    }

    $files = [...glob(base_path(COGNITIVE_RULES.'/*.inc')) ?: [], ...glob(base_path(COGNITIVE_RULES.'/Relaxed/*.inc')) ?: []];
    $process = new SymfonyProcess(
        [PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '-c', 'tests/Fixtures/CognitiveComplexity/phpstan.neon', '--error-format=json', '--no-progress', '--memory-limit=1G', ...$files],
        base_path(),
        ['PAO_DISABLE' => '1', 'XDEBUG_MODE' => 'off'],
    );
    $process->setTimeout(300)->run();

    $output = $process->getOutput();
    /** @var array{files: array<string, array{messages: list<array{line: int, identifier: string, message: string}>}>} $report */
    $report = json_decode(mb_substr($output, (int) mb_strpos($output, '{"totals"')), true, flags: JSON_THROW_ON_ERROR);

    $findings = [];
    foreach ($report['files'] as $file => $entry) {
        $findings[mb_substr($file, mb_strlen(base_path(COGNITIVE_RULES.'/')))] = $entry['messages'];
    }

    return $findings;
}

/**
 * @return list<string>
 */
function cognitiveMessages(string $file): array
{
    return array_column(cognitiveFindings()[$file] ?? [], 'message');
}

it('reports an over-limit method with the score, the limit and the top three contributors', function (): void {
    expect(cognitiveMessages('Tangled.php.inc')[0])->toBe(
        'Cognitive complexity for "CcFixtures\Rules\Tangled::run()" is 6, keep it under 5. '
        .'Biggest contributors: nested if (line 13, +2), foreach (line 12, +1), && chain (line 13, +1).'
    );
});

it('reports an over-limit function by its own name and leaves a calm method alone', function (): void {
    $messages = cognitiveMessages('Tangled.php.inc');

    expect($messages)->toHaveCount(2)
        ->and($messages[1])->toContain('"tangledFunction()" is 6')
        ->and(implode(' ', $messages))->not->toContain('calm');
});

it('reports a class whose methods add up past the class limit, naming the heaviest', function (): void {
    expect(cognitiveMessages('ManySmallMethods.php.inc'))->toBe([
        'Class cognitive complexity for "CcFixtures\Rules\ManySmallMethods" is 13, keep it under 12. Heaviest methods: a() +3, b() +3, c() +3.',
    ]);
});

it('gives every error a stable identifier', function (): void {
    $identifiers = collect(cognitiveFindings())->flatten(1)->pluck('identifier')->unique()->sort()->values()->all();

    expect($identifiers)->toBe([
        'cognitiveComplexity.class',
        'cognitiveComplexity.function',
        'cognitiveComplexity.overrideInvalidMax',
        'cognitiveComplexity.overrideMissingReason',
        'cognitiveComplexity.uselessOverride',
    ]);
});

it('lets #[AllowComplexity] raise the limit of one symbol, by name or position, on a method or a class', function (): void {
    $methods = implode("\n", cognitiveMessages('Overrides.php.inc'));

    expect($methods)->not->toContain('::allowed()')
        ->and($methods)->not->toContain('::positional()')
        ->and($methods)->not->toContain('"CcFixtures\Rules\ClassOverride"');
});

it('still reports a symbol that exceeds its own override', function (): void {
    $finding = collect(cognitiveFindings()['Overrides.php.inc'])->firstWhere('identifier', 'cognitiveComplexity.function');

    expect($finding['message'] ?? '')->toStartWith(
        'Cognitive complexity for "CcFixtures\Rules\ExceedsOverride::exceeds()" is 10, keep it under 7. '
    );
});

it('rejects an override with a blank reason', function (): void {
    $finding = collect(cognitiveFindings()['Overrides.php.inc'])->firstWhere('identifier', 'cognitiveComplexity.overrideMissingReason');

    expect($finding)->toMatchArray([
        'line' => 28,
        'message' => '#[AllowComplexity] on "CcFixtures\Rules\Overrides::blankReason()" needs a non-empty literal reason.',
    ]);
});

it('rejects an override that does not raise the limit, on a method or a class', function (): void {
    $useless = collect(cognitiveFindings()['Overrides.php.inc'])->where('identifier', 'cognitiveComplexity.uselessOverride')->pluck('message')->all();

    expect($useless)->toBe([
        '#[AllowComplexity(max: 5)] on "CcFixtures\Rules\Overrides::useless()" is useless: the limit is already 5. Remove it.',
        '#[AllowComplexity(max: 12)] on "CcFixtures\Rules\UselessClassOverride" is useless: the limit is already 12. Remove it.',
    ]);
});

it('applies a path limit, and judges an override against it', function (): void {
    expect(cognitiveMessages('Relaxed/Tangled.php.inc'))->toBe([
        '#[AllowComplexity(max: 10)] on "CcFixtures\Rules\Relaxed\Tangled::pathAwareUseless()" is useless: the limit is already 12. Remove it.',
    ]);
});

it('ignores an attribute of the same name from another namespace', function (): void {
    expect(cognitiveMessages('Foreign.php.inc'))->toHaveCount(1)
        ->and(cognitiveMessages('Foreign.php.inc')[0])->toStartWith('Cognitive complexity for "CcFixtures\Foreign\Impostor::run()" is 6, keep it under 5.');
});

it('rejects an override whose max is a constant or negative', function (): void {
    $invalid = collect(cognitiveFindings()['Overrides.php.inc'])->where('identifier', 'cognitiveComplexity.overrideInvalidMax')->pluck('message')->all();

    expect($invalid)->toBe([
        '#[AllowComplexity] on "CcFixtures\Rules\InvalidMax::constant()" needs a literal, non-negative integer max.',
        '#[AllowComplexity] on "CcFixtures\Rules\InvalidMax::negative()" needs a literal, non-negative integer max.',
    ]);
});

it('does not let a class override raise the limit of its methods', function (): void {
    $messages = cognitiveMessages('Overrides.php.inc');

    expect(implode("\n", $messages))
        ->toContain('"CcFixtures\Rules\ClassOverrideMethodOver::tangled()" is 6, keep it under 5.')
        ->not->toContain('Class cognitive complexity for "CcFixtures\Rules\ClassOverrideMethodOver"');
});
