<?php

declare(strict_types=1);

use App\Support\ApiDocs\DataSchema;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Support\Generator\Components;
use Spatie\LaravelData\Attributes\Computed;
use Spatie\LaravelData\Attributes\Hidden;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;
use Spatie\LaravelData\Optional;
use Spatie\LaravelData\Support\DataConfig;

enum ApiDocsFixtureColour: string
{
    case Red = 'red';
    case Blue = 'blue';
}

enum ApiDocsFixtureSize: int
{
    case Small = 1;
    case Large = 2;
}

final class ApiDocsFixtureChildData extends Data
{
    public function __construct(public string $name, public ?self $parent = null) {}
}

final class ApiDocsFixtureData extends Data
{
    #[Computed]
    public string $shout;

    /**
     * @param  list<ApiDocsFixtureChildData>  $children
     * @param  list<string>  $tags
     * @param  array<string, int>  $totals
     */
    public function __construct(
        public string $title,
        public ?string $subtitle,
        public int $count,
        public float $ratio,
        public bool $active,
        public ApiDocsFixtureColour $colour,
        public ?ApiDocsFixtureSize $size,
        public CarbonImmutable $seen_at,
        public ApiDocsFixtureChildData $child,
        public ?ApiDocsFixtureChildData $spare,
        public array $children,
        public array $tags,
        public array $totals,
        public array $anything,
        public string|int $either,
        #[Hidden]
        public string $secret,
        public Lazy|string $later,
        public Optional|string $sometimes,
        #[MapOutputName('display_name')]
        public string $displayName,
    ) {
        $this->shout = mb_strtoupper($title);
    }
}

/**
 * @return array{schema: array<string, mixed>, components: array<string, mixed>}
 */
function apiDocsFixtureSchema(): array
{
    $components = new Components();
    $schema = new DataSchema($components, resolve(DataConfig::class));
    $schema->reference(ApiDocsFixtureData::class);

    $all = json_decode((string) json_encode($components), true)['schemas'];

    return ['schema' => $all['ApiDocsFixtureData'], 'components' => $all];
}

it('leaves out a hidden property and names the ones not always sent', function (): void {
    ['schema' => $schema] = apiDocsFixtureSchema();

    expect($schema['properties'])->not->toHaveKeys(['secret', 'later', 'sometimes', 'displayName'])
        ->toHaveKeys(['title', 'shout', 'display_name'])
        ->and($schema['required'])->toBe(array_keys($schema['properties']))
        ->and($schema['description'])->toBe('Sent only when it was loaded: later, sometimes.');
});

it('marks a nullable property as nullable', function (): void {
    ['schema' => $schema] = apiDocsFixtureSchema();

    expect($schema['properties']['subtitle']['type'])->toBe(['string', 'null'])
        ->and($schema['properties']['title']['type'])->toBe('string')
        ->and($schema['properties']['spare'])->toBe(['anyOf' => [['$ref' => '#/components/schemas/ApiDocsFixtureChildData'], ['type' => 'null']]]);
});

it('gives a backed enum property an enum of its backed values', function (): void {
    ['schema' => $schema] = apiDocsFixtureSchema();

    expect($schema['properties']['colour'])->toBe(['type' => 'string', 'enum' => ['red', 'blue']])
        ->and($schema['properties']['size'])->toBe(['type' => ['integer', 'null'], 'enum' => [1, 2, null]]);
});

it('types scalars, dates, lists and nested data, and documents the rest as any value', function (): void {
    ['schema' => $schema, 'components' => $components] = apiDocsFixtureSchema();
    $properties = $schema['properties'];
    $child = ['$ref' => '#/components/schemas/ApiDocsFixtureChildData'];

    expect($properties['count'])->toBe(['type' => 'integer'])
        ->and($properties['ratio'])->toBe(['type' => 'number'])
        ->and($properties['active'])->toBe(['type' => 'boolean'])
        ->and($properties['seen_at'])->toBe(['type' => 'string', 'format' => 'date-time'])
        ->and($properties['child'])->toBe($child)
        ->and($properties['children'])->toBe(['type' => 'array', 'items' => $child])
        ->and($properties['tags'])->toBe(['type' => 'array', 'items' => ['type' => 'string']])
        ->and($properties['totals'])->toBe([])
        ->and($properties['anything'])->toBe([])
        ->and($properties['either'])->toBe([])
        ->and($components['ApiDocsFixtureChildData']['properties'])->toHaveKeys(['name', 'parent']);
});
