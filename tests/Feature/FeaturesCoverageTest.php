<?php

declare(strict_types=1);

use App\Enums\KnownFeatures;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * The same rules as bin/feature-inventory, computed in-process.
 *
 * @return list<array{kind: string, name: string}>
 */
function featureInventory(): array
{
    $entities = [];

    Artisan::call('route:list', ['--json' => true, '--except-vendor' => true]);
    $routes = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    foreach ($routes as $route) {
        $name = (string) ($route['name'] ?? '');

        if ($name === '' || preg_match('/^(sanctum|ignition|boost|livewire|telescope|horizon|pail|storage)\./', $name) === 1) {
            continue;
        }

        $entities[] = [
            'kind' => str_starts_with((string) $route['uri'], 'api/') ? 'api-route' : 'route',
            'name' => $name,
        ];
    }

    $basenames = fn (string $glob): array => array_map(
        fn (string $path): string => basename($path, '.php'),
        File::glob(base_path($glob)),
    );

    foreach ($basenames('app/Actions/*.php') as $name) {
        $entities[] = ['kind' => 'action', 'name' => $name];
    }

    foreach (array_keys(Artisan::all()) as $name) {
        if (str_starts_with($name, 'app:')) {
            $entities[] = ['kind' => 'command', 'name' => $name];
        }
    }

    foreach ($basenames('app/Mcp/Tools/*.php') as $name) {
        $entities[] = ['kind' => 'mcp-tool', 'name' => $name];
    }

    foreach ($basenames('app/Ai/Tools/*.php') as $name) {
        $entities[] = ['kind' => 'ai-tool', 'name' => $name];
    }

    foreach ([...array_column(KnownFeatures::cases(), 'value'), KnownFeatures::API_RATE_TIER] as $flag) {
        $entities[] = ['kind' => 'flag', 'name' => $flag];
    }

    foreach ($basenames('config/*.php') as $name) {
        $entities[] = ['kind' => 'config', 'name' => $name];
    }

    return array_values(array_unique($entities, SORT_REGULAR));
}

function featuresMention(string $text, string $needle): bool
{
    return preg_match('/\b'.preg_quote($needle, '/').'\b/', $text) === 1;
}

/**
 * @return list<array{kind: string, name: string, reason?: string, alias?: string}>
 */
function featuresAllowlist(): array
{
    return json_decode(
        (string) file_get_contents(base_path('tests/Fixtures/features-allowlist.json')),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
}

it('Features file mentions or allowlists every inventory entity', function (): void {
    $text = (string) file_get_contents(base_path('FEATURES.md'));
    $allowed = [];

    foreach (featuresAllowlist() as $entry) {
        $allowed[$entry['kind'].'|'.$entry['name']] = $entry['alias'] ?? null;
    }

    $missing = [];

    foreach (featureInventory() as $entity) {
        $key = $entity['kind'].'|'.$entity['name'];

        if (featuresMention($text, $entity['name']) || (isset($allowed[$key]) && featuresMention($text, $allowed[$key]))) {
            continue;
        }

        if (! array_key_exists($key, $allowed)) {
            $missing[] = $key;
        }
    }

    expect($missing)->toBe([], 'Mention these in FEATURES.md or add them to tests/Fixtures/features-allowlist.json');
});

it('Features allowlist has no stale entries and every entry says why', function (): void {
    $inventory = array_map(fn (array $entity): string => $entity['kind'].'|'.$entity['name'], featureInventory());
    $text = (string) file_get_contents(base_path('FEATURES.md'));
    $problems = [];

    foreach (featuresAllowlist() as $entry) {
        $key = $entry['kind'].'|'.$entry['name'];

        if (! in_array($key, $inventory, true)) {
            $problems[] = "stale: {$key}";
        }

        if (isset($entry['alias'])) {
            if (! featuresMention($text, $entry['alias'])) {
                $problems[] = "alias not in FEATURES.md: {$key} => {$entry['alias']}";
            }
        } elseif (mb_strlen($entry['reason'] ?? '') < 15) {
            $problems[] = "reason too short: {$key}";
        }
    }

    expect($problems)->toBe([]);
});
