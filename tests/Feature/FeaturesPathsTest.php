<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

it('Every path FEATURES.md cites exists', function (): void {
    expect(docReferenceProblems(base_path('FEATURES.md')))->toBe([]);
});

it('Every app command FEATURES.md names is registered', function (): void {
    $text = (string) file_get_contents(base_path('FEATURES.md'));
    preg_match_all('/\bapp:[a-z:-]+/', $text, $matches);
    $registered = array_keys(Artisan::all());

    expect(array_values(array_diff(array_unique($matches[0]), $registered)))->toBe([]);
});
