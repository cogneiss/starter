<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * Colours come from the brand tokens and durations from `resources/js/lib/motion.ts`
 * (see `.ai/rules/ux.md`). A hex literal or a hard-coded duration in the
 * frontend skips both, and reduced motion cannot zero a duration it never
 * hears about. This scans every app-owned TS and TSX file, so a file merged
 * later is covered without anyone listing it.
 *
 * Exemptions live in `config/conventions.php` under `ux_token_exemptions`, as a
 * repo path (or a directory) with the reason it is allowed.
 */

/**
 * Blank out comments, keeping every newline so a reported line number is the
 * line in the file. A `//` counts only at the start of a line or after
 * whitespace, so the one inside `https://` survives.
 */
function uxTokenStripComments(string $source): string
{
    $blank = fn (array $match): string => (string) preg_replace('/[^\n]/', ' ', $match[0]);

    $withoutBlocks = preg_replace_callback('~/\*.*?\*/~s', $blank, $source);
    $withoutLines = preg_replace_callback('~(?<![^\s])//[^\n]*~', $blank, (string) $withoutBlocks);

    return (string) $withoutLines;
}

/**
 * The last top-level argument of every `setTimeout(` and `setInterval(` call
 * whose delay is a non-zero number written inline, as `[offset, text]`.
 *
 * @return list<array{int, string}>
 */
function uxTokenTimerLiterals(string $code): array
{
    preg_match_all('/\bset(?:Timeout|Interval)\s*\(/', $code, $calls, PREG_OFFSET_CAPTURE);

    $found = [];

    foreach ($calls[0] as [$call, $start]) {
        $depth = 1;
        $quote = null;
        $commas = [];
        $length = mb_strlen($code);

        for ($i = $start + mb_strlen($call); $i < $length && $depth > 0; $i++) {
            $char = $code[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if (in_array($char, ['"', "'", '`'], true)) {
                $quote = $char;
            } elseif (in_array($char, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($char, [')', ']', '}'], true)) {
                $depth--;
            } elseif ($char === ',' && $depth === 1) {
                $commas[] = $i;
            }
        }

        if ($depth !== 0) {
            continue;
        }

        $end = $i - 1;
        $delay = '';

        while ($commas !== [] && $delay === '') {
            $comma = array_pop($commas);
            $delay = mb_trim(mb_substr($code, $comma + 1, $end - $comma - 1));
            $end = $comma;
        }

        if (preg_match('/^\d[\d_]*(?:\.\d+)?$/', $delay) === 1 && (float) str_replace('_', '', $delay) > 0) {
            $found[] = [$start, $delay];
        }
    }

    return $found;
}

/**
 * @return list<string> one `line: reason` entry per hit
 */
function uxTokenProblems(string $source): array
{
    $code = uxTokenStripComments((string) preg_replace('/[^\x00-\x7F]/u', '?', $source));
    $lineOf = fn (int $offset): int => mb_substr_count(mb_substr($code, 0, $offset), "\n") + 1;

    $patterns = [
        'hex colour' => '/(?<![\w&#])#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![\w-])/',
        'Tailwind duration or delay' => '/(?<![\w-])(?:duration|delay)-(?:\d+|\[[^\]\n]+\])/',
        'duration string literal' => '/([\'"`])\s*\d+(?:\.\d+)?\s*m?s\s*\1/',
        'numeric duration key' => '/\bduration\s*:\s*\d/',
    ];

    $problems = [];

    foreach ($patterns as $reason => $pattern) {
        preg_match_all($pattern, $code, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [$text, $offset]) {
            $problems[$lineOf($offset)][] = "{$reason} `{$text}`";
        }
    }

    foreach (uxTokenTimerLiterals($code) as [$offset, $delay]) {
        $problems[$lineOf($offset)][] = "timer delay `{$delay}`";
    }

    ksort($problems);

    $lines = [];

    foreach ($problems as $line => $reasons) {
        foreach ($reasons as $reason) {
            $lines[] = "{$line}: {$reason}";
        }
    }

    return $lines;
}

/**
 * @return array<string, string> repo path => reason
 */
function uxTokenExemptions(): array
{
    /** @var array<string, string> */
    return config()->array('conventions.ux_token_exemptions');
}

function uxTokenIsExempt(string $path): bool
{
    return array_any(array_keys(uxTokenExemptions()), fn (string $exempt): bool => $path === $exempt || str_starts_with($path, mb_rtrim($exempt, '/').'/'));
}

it('flags a hex colour in code and ignores one in a comment', function (): void {
    expect(uxTokenProblems("const a = '#fff';"))->toBe(['1: hex colour `#fff`'])
        ->and(uxTokenProblems("x = 'bg-[#1b1b18]';"))->toBe(['1: hex colour `#1b1b18`'])
        ->and(uxTokenProblems("x = '#19140035';"))->toBe(['1: hex colour `#19140035`'])
        ->and(uxTokenProblems("// was #fff\n/* #123456 */ const a = 1;"))->toBe([])
        ->and(uxTokenProblems("x = '#main-content'; y = '#abcd'; z = 'https://a.test/#frag';"))->toBe([]);
});

it('flags a Tailwind duration or delay and leaves a named one alone', function (): void {
    expect(uxTokenProblems('c = "transition duration-300 delay-[2s]";'))->toBe([
        '1: Tailwind duration or delay `duration-300`',
        '1: Tailwind duration or delay `delay-[2s]`',
    ])
        ->and(uxTokenProblems('c = "dark:duration-75";'))->toHaveCount(1)
        ->and(uxTokenProblems('c = "transition-colors ease-out";'))->toBe([]);
});

it('flags a millisecond or second string literal', function (): void {
    expect(uxTokenProblems("s = { transitionDuration: '200ms' };"))->toBe(["1: duration string literal `'200ms'`"])
        ->and(uxTokenProblems('s = "0.3s";'))->toHaveCount(1)
        ->and(uxTokenProblems('s = `${ms}ms`; t = "items";'))->toBe([]);
});

it('flags a timer with a non-zero numeric delay, across lines too', function (): void {
    expect(uxTokenProblems('setTimeout(() => go(), 50);'))->toBe(['1: timer delay `50`'])
        ->and(uxTokenProblems("window.setInterval(\n    () => tick({ a: f(1) }),\n    1_000,\n);"))->toHaveCount(1)
        ->and(uxTokenProblems('setTimeout(() => go(), 0);'))->toBe([])
        ->and(uxTokenProblems('setTimeout(() => go());'))->toBe([])
        ->and(uxTokenProblems('window.setTimeout(() => go(), DEBOUNCE_MS);'))->toBe([]);
});

it('flags a numeric duration key', function (): void {
    expect(uxTokenProblems('const t = { duration: 150 };'))->toBe(['1: numeric duration key `duration: 1`'])
        ->and(uxTokenProblems('toast({ duration: Infinity });'))->toBe([]);
});

it('reports the line a problem is on', function (): void {
    expect(uxTokenProblems("a\n/* two\nlines */\nb = '#abc';"))->toBe(['4: hex colour `#abc`']);
});

it('keeps hex colours and hard-coded durations out of the app-owned frontend', function (): void {
    $files = Finder::create()
        ->files()
        ->in(base_path('resources/js'))
        ->exclude(['actions', 'routes', 'wayfinder'])
        ->name(['*.ts', '*.tsx'])
        ->notName(['*.d.ts', '*.test.ts', '*.test.tsx']);

    expect(iterator_count($files))->toBeGreaterThan(50);

    $offenders = [];

    foreach ($files as $file) {
        $path = 'resources/js/'.str_replace('\\', '/', $file->getRelativePathname());

        if (uxTokenIsExempt($path)) {
            continue;
        }

        foreach (uxTokenProblems($file->getContents()) as $problem) {
            $offenders[] = "{$path}:{$problem}";
        }
    }

    expect($offenders)->toBe([], <<<'TEXT'

    Colours come from the brand tokens and durations from resources/js/lib/motion.ts.
    Use a token or a named transition, or add the path to ux_token_exemptions in
    config/conventions.php with the reason it is allowed.
    TEXT);
});

it('keeps the exemptions honest', function (): void {
    foreach (uxTokenExemptions() as $path => $reason) {
        expect(file_exists(base_path($path)))->toBeTrue("{$path} no longer exists, remove its exemption")
            ->and(mb_strlen($reason))->toBeGreaterThanOrEqual(15);
    }
});
