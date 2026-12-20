<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * @return list<string>
 */
function featuresBackticked(): array
{
    $text = (string) file_get_contents(base_path('FEATURES.md'));
    preg_match_all('/`([^`\n]+)`/', $text, $matches);

    return array_values(array_unique($matches[1]));
}

it('Every path FEATURES.md cites exists', function (): void {
    $prefixes = '/^(app|config|routes|resources|database|tests|bin|\.ai|\.githooks|wiki)\//';
    $missing = [];

    foreach (featuresBackticked() as $token) {
        if (preg_match($prefixes, $token) !== 1 || str_contains($token, ' ')) {
            continue;
        }

        $found = str_contains($token, '*')
            ? File::glob(base_path($token)) !== []
            : file_exists(base_path($token));

        if (! $found) {
            $missing[] = $token;
        }
    }

    expect($missing)->toBe([]);
});

it('Every app command FEATURES.md names is registered', function (): void {
    $text = (string) file_get_contents(base_path('FEATURES.md'));
    preg_match_all('/\bapp:[a-z:-]+/', $text, $matches);
    $registered = array_keys(Artisan::all());

    expect(array_values(array_diff(array_unique($matches[0]), $registered)))->toBe([]);
});
