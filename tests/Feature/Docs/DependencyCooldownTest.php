<?php

declare(strict_types=1);

const COOLDOWN_FLOOR_SECONDS = 86400;

it('sets a composer cooldown period of at least one day', function (): void {
    /** @var array{config?: array{policy?: array{cooldown?: array{period?: string}}}} $manifest */
    $manifest = json_decode((string) file_get_contents(base_path('composer.json')), true, flags: JSON_THROW_ON_ERROR);

    $period = $manifest['config']['policy']['cooldown']['period'] ?? null;

    expect($period)->toBeString('composer.json config.policy.cooldown.period is missing. Composer would install a release the day it publishes.');

    $seconds = strtotime('+'.$period, 0);

    expect($seconds)->not->toBeFalse("composer.json cooldown period \"{$period}\" does not parse as a duration.")
        ->and($seconds)->toBeGreaterThanOrEqual(COOLDOWN_FLOOR_SECONDS, "composer.json cooldown period \"{$period}\" is shorter than one day.");
});

it('sets a bun minimumReleaseAge of at least one day', function (): void {
    $bunfig = (string) file_get_contents(base_path('bunfig.toml'));

    preg_match('/^\[install\]\s*$(.*?)(?=^\[|\z)/ms', $bunfig, $section);
    preg_match('/^\s*minimumReleaseAge\s*=\s*(\d+)\s*(?:#.*)?$/m', $section[1] ?? '', $age);

    expect($age[1] ?? null)->not->toBeNull('bunfig.toml [install] minimumReleaseAge is missing. Bun would install a release the day it publishes.')
        ->and((int) $age[1])->toBeGreaterThanOrEqual(COOLDOWN_FLOOR_SECONDS, 'bunfig.toml minimumReleaseAge is shorter than one day (86400 seconds).');
});
