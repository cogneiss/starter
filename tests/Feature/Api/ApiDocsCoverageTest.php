<?php

declare(strict_types=1);

use App\Enums\FilterType;
use App\Models\Organization;
use App\Models\User;
use App\Resources\ResourceContract;
use App\Resources\ResourceRegistry;
use App\Resources\WritableResource;
use App\Support\ApiAbilities;
use App\Support\OrganizationContext;
use App\Support\ResourceFilter;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Facades\Schema;

/**
 * The document is written from the registry, so every expectation here is read
 * from the registry too: a resource added later is held to the same rules.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->member = User::factory()->forOrganization($this->organization)->create();
});

/**
 * @return array<string, mixed>
 */
function openApiDocument(User $reader): array
{
    $document = test()->actingAs($reader)->getJson('/docs/api.json')->assertOk()->json();

    // A later API call must authenticate with its token, not this session.
    auth()->forgetGuards();

    return $document;
}

/**
 * @return array<string, ResourceContract>
 */
function documentedResources(): array
{
    return resolve(ResourceRegistry::class)->all();
}

/**
 * Every operation, keyed "method path".
 *
 * @param  array<string, mixed>  $document
 * @return array<string, array<string, mixed>>
 */
function openApiOperations(array $document): array
{
    $operations = [];

    foreach ($document['paths'] as $path => $item) {
        foreach ($item as $method => $operation) {
            $operations[$method.' '.$path] = $operation;
        }
    }

    return $operations;
}

/**
 * @param  array<string, mixed>  $document
 * @param  array<string, mixed>  $schema
 * @return array<string, mixed>
 */
function openApiResolve(array $document, array $schema): array
{
    return isset($schema['$ref']) ? $document['components']['schemas'][basename((string) $schema['$ref'])] : $schema;
}

/**
 * @param  array<string, mixed>  $operation
 * @return array<string, array<string, mixed>>
 */
function openApiParameters(array $operation): array
{
    return array_column($operation['parameters'] ?? [], null, 'name');
}

/**
 * A real list response for the resource, seeded with a record of its own when
 * the test's organization does not already hold one.
 *
 * @return array<string, mixed>
 */
function apiListResponse(ResourceContract $resource, Organization $organization, User $member): array
{
    auth()->setUser($member);

    $empty = resolve(OrganizationContext::class)
        ->runAs($organization, fn (): bool => $resource->scopedQuery()->doesntExist());

    auth()->forgetGuards();

    if ($empty) {
        $model = $resource->model();
        $table = new $model()->getTable();

        $model::factory()->create(array_filter([
            'organization_id' => Schema::hasColumn($table, 'organization_id') ? $organization->id : null,
            'user_id' => Schema::hasColumn($table, 'user_id') ? $member->id : null,
        ]));
    }

    [, $bearer] = apiBearer($organization, abilities: ApiAbilities::all(), user: $member);

    $response = test()->withHeader('Authorization', $bearer)->getJson('/api/v1/'.$resource->key())->assertOk()->json();

    auth()->forgetGuards();

    return $response;
}

it('documented resources equal the registered resources', function (): void {
    $paths = array_keys(openApiDocument($this->member)['paths']);

    $segments = array_values(array_unique(array_filter(array_map(
        fn (string $path): string => explode('/', $path)[1],
        $paths,
    ))));

    expect($segments)->toEqualCanonicalizing(resolve(ResourceRegistry::class)->keys());
});

it('every resource documents its list and show operations', function (): void {
    $paths = openApiDocument($this->member)['paths'];

    foreach (resolve(ResourceRegistry::class)->keys() as $key) {
        expect($paths['/'.$key])->toHaveKey('get')
            ->and($paths['/'.$key.'/{id}'])->toHaveKey('get');
    }
});

it('write operations follow WritableResource', function (): void {
    $paths = openApiDocument($this->member)['paths'];

    foreach (documentedResources() as $key => $resource) {
        $writable = $resource instanceof WritableResource;

        expect(array_keys($paths['/'.$key]))->toEqualCanonicalizing($writable ? ['get', 'post'] : ['get'])
            ->and(array_keys($paths['/'.$key.'/{id}']))->toEqualCanonicalizing($writable ? ['get', 'patch', 'delete'] : ['get']);
    }
});

it('a newly registered resource is documented without code changes', function (): void {
    $key = withFakeResource();

    $paths = openApiDocument($this->member)['paths'];

    expect($paths)->toHaveKeys(['/'.$key, '/'.$key.'/{id}']);
});

it('the generic routes are not documented', function (): void {
    foreach (array_keys(openApiDocument($this->member)['paths']) as $path) {
        expect($path)->not->toContain('{resource}');
    }
});

it('every reference in the document resolves', function (): void {
    $document = openApiDocument($this->member);
    $references = [];

    array_walk_recursive($document, function (mixed $value, int|string $key) use (&$references): void {
        if ($key === '$ref') {
            $references[] = (string) $value;
        }
    });

    expect($references)->not->toBeEmpty();

    foreach (array_unique($references) as $reference) {
        expect($reference)->toStartWith('#/components/');

        [$section, $name] = explode('/', mb_substr($reference, mb_strlen('#/components/')), 2);

        expect($document['components'][$section] ?? [])->toHaveKey($name);
    }
});

it('operations name the token ability they need', function (): void {
    $operations = openApiOperations(openApiDocument($this->member));
    unset($operations['get /']);

    expect($operations)->not->toBeEmpty();

    foreach ($operations as $name => $operation) {
        [$method, $path] = explode(' ', $name);
        $verb = $method === 'get' ? 'read' : 'write';

        expect($operation['x-required-ability'])->toBe($verb.':'.explode('/', $path)[1]);
    }
});

it('bearer security covers every operation', function (): void {
    $document = openApiDocument($this->member);
    $schemes = $document['components']['securitySchemes'];

    expect($schemes)->toHaveCount(1);

    $name = array_key_first($schemes);

    expect($schemes[$name])->toMatchArray(['type' => 'http', 'scheme' => 'bearer']);

    foreach (openApiOperations($document) as $operation) {
        $security = $operation['security'] ?? $document['security'];

        expect(array_merge(...$security))->toHaveKey($name);
    }
});

it('list parameters follow the resource definition', function (): void {
    $paths = openApiDocument($this->member)['paths'];

    foreach (documentedResources() as $key => $resource) {
        $parameters = openApiParameters($paths['/'.$key]['get']);
        $filters = array_map(
            fn (ResourceFilter $filter): string => 'f['.$filter->key.']'.($filter->type === FilterType::MultiSelect ? '[]' : ''),
            $resource->filters(),
        );

        expect(array_keys($parameters))->toEqualCanonicalizing(['q', 'sort', 'dir', 'page', 'per', 'include', ...$filters])
            ->and(array_unique(array_column($parameters, 'in')))->toBe(['query'])
            ->and($parameters['sort']['schema']['enum'])->toBe($resource->sortable())
            ->and($parameters['dir']['schema']['enum'])->toBe(['asc', 'desc'])
            ->and($parameters['page']['schema']['minimum'])->toBe(1)
            ->and($parameters['per']['schema'])->toMatchArray(['minimum' => 1, 'maximum' => 100])
            ->and($parameters['include']['schema']['items']['enum'] ?? [])->toBe($resource->includes());
    }
});

it('documented filter parameters are accepted by the api', function (): void {
    $paths = openApiDocument($this->member)['paths'];
    $sent = 0;

    foreach (documentedResources() as $key => $resource) {
        apiListResponse($resource, $this->organization, $this->member);

        auth()->setUser($this->member);

        $options = resolve(OrganizationContext::class)->runAs($this->organization, function () use ($resource): array {
            // The audit log offers only members who have done something.
            activity()->causedBy($this->member)->log('seen');

            return array_column(array_map(
                fn (ResourceFilter $filter): array => [$filter->key, $filter->options],
                $resource->filters(),
            ), 1, 0);
        });

        auth()->forgetGuards();

        [, $bearer] = apiBearer($this->organization, abilities: ApiAbilities::all(), user: $this->member);

        foreach (openApiParameters($paths['/'.$key]['get']) as $name => $parameter) {
            if (preg_match('/^f\[([^\]]+)\]/', $name, $match) !== 1) {
                continue;
            }

            $filter = $match[1];
            $schema = $parameter['schema'];

            if (($parameter['style'] ?? null) === 'deepObject') {
                $bound = array_key_first($schema['properties']);
                $value = ($schema['properties'][$bound]['format'] ?? null) === 'date' ? '2026-01-01' : '1';
                $pair = $name.'['.$bound.']';
            } else {
                $value = $schema['enum'][0] ?? $options[$filter][0] ?? null;
                $pair = $name;
            }

            expect($value)->not->toBeNull('No valid value for '.$key.' '.$name);

            $echoed = $this->withHeader('Authorization', $bearer)
                ->getJson('/api/v1/'.$key.'?'.rawurlencode($pair).'='.rawurlencode((string) $value))
                ->assertOk()
                ->json('query.filters');

            auth()->forgetGuards();
            $sent++;

            expect($echoed)->toHaveKey($filter);

            if (($schema['type'] ?? null) === 'array') {
                expect($echoed[$filter])->toBe([$value]);
            }
        }
    }

    expect($sent)->toBeGreaterThan(0);
});

it('id parameters are uuids where the model uses them', function (): void {
    $paths = openApiDocument($this->member)['paths'];

    foreach (documentedResources() as $key => $resource) {
        $uuid = in_array(HasUuids::class, class_uses_recursive($resource->model()), true);
        $schema = openApiParameters($paths['/'.$key.'/{id}']['get'])['id']['schema'];

        expect($schema['format'] ?? null)->toBe($uuid ? 'uuid' : null);
    }
});

it('the write 422 and the per description say what the api does', function (): void {
    $paths = openApiDocument($this->member)['paths'];

    foreach (documentedResources() as $key => $resource) {
        expect(openApiParameters($paths['/'.$key]['get'])['per']['description'])->toContain('below 10 becomes 10');

        if ($resource instanceof WritableResource) {
            expect($paths['/'.$key]['post']['responses'][422]['description'])->toContain('reused with a different request');
        }
    }
});

it('writes document the idempotency key', function (): void {
    config(['api.idempotency_required' => true]);

    $writes = array_filter(
        openApiOperations(openApiDocument($this->member)),
        fn (string $name): bool => ! str_starts_with($name, 'get '),
        ARRAY_FILTER_USE_KEY,
    );

    expect($writes)->not->toBeEmpty();

    foreach ($writes as $name => $operation) {
        $header = openApiParameters($operation)['Idempotency-Key'];

        expect($header['in'])->toBe('header')
            ->and($header['schema']['maxLength'])->toBe(255)
            ->and($header['required'] ?? false)->toBe(str_starts_with($name, 'post '))
            ->and($operation['responses'])->toHaveKey(400);
    }
});

it('every operation documents auth and rate limit errors', function (): void {
    foreach (openApiOperations(openApiDocument($this->member)) as $operation) {
        expect($operation['responses'])->toHaveKeys([401, 403, 429])
            ->and($operation['responses'][429]['headers'])->toHaveKey('Retry-After');
    }
});

it('show and write operations document their error responses', function (): void {
    foreach (openApiOperations(openApiDocument($this->member)) as $name => $operation) {
        if (str_ends_with($name, '/{id}')) {
            expect($operation['responses'])->toHaveKey(404);
        }

        if (str_starts_with($name, 'post ') || str_starts_with($name, 'patch ')) {
            expect($operation['responses'])->toHaveKey(422);
        }
    }
});

it('error responses share one schema', function (): void {
    $document = openApiDocument($this->member);

    expect($document['components']['schemas']['Error']['properties'])->toHaveKeys(['message', 'reference']);

    foreach (openApiOperations($document) as $operation) {
        expect($operation['responses'])->toHaveKey(500);

        foreach ($operation['responses'] as $status => $response) {
            if ($status >= 400) {
                expect($response['content']['application/json']['schema'])->toBe(['$ref' => '#/components/schemas/Error']);
            }
        }
    }
});

it('success responses document the rate limit headers', function (): void {
    foreach (openApiOperations(openApiDocument($this->member)) as $operation) {
        $successes = array_filter($operation['responses'], fn (int $status): bool => $status < 300, ARRAY_FILTER_USE_KEY);

        expect($successes)->toHaveCount(1)
            ->and(array_first($successes)['headers'])
            ->toHaveKeys(['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset']);
    }
});

it('list responses match the documented envelope', function (): void {
    $document = openApiDocument($this->member);

    foreach (documentedResources() as $key => $resource) {
        $response = apiListResponse($resource, $this->organization, $this->member);
        $schema = openApiResolve($document, $document['paths']['/'.$key]['get']['responses'][200]['content']['application/json']['schema']);

        expect(array_keys($response))->toEqualCanonicalizing(array_keys($schema['properties']));
    }
});

it('rows match the documented schema', function (): void {
    $document = openApiDocument($this->member);

    foreach (documentedResources() as $key => $resource) {
        $rows = apiListResponse($resource, $this->organization, $this->member)['rows'];
        $schema = $document['paths']['/'.$key]['get']['responses'][200]['content']['application/json']['schema'];
        $row = openApiResolve($document, $schema['properties']['rows']['items']);

        expect($rows)->not->toBeEmpty('No row could be seeded for '.$key)
            ->and(array_keys($rows[0]))->toEqualCanonicalizing(array_keys($row['properties']));
    }
});

it('write bodies follow the resource rules', function (): void {
    $paths = openApiDocument($this->member)['paths'];
    $writable = array_filter(documentedResources(), fn (ResourceContract $resource): bool => $resource instanceof WritableResource);

    expect($writable)->not->toBeEmpty();

    foreach ($writable as $key => $resource) {
        $bodies = [
            [$paths['/'.$key]['post'], $resource->storeRules()],
            [$paths['/'.$key.'/{id}']['patch'], $resource->updateRules()],
        ];

        foreach ($bodies as [$operation, $rules]) {
            $schema = $operation['requestBody']['content']['application/json']['schema'];
            $required = array_keys(array_filter(
                $rules,
                fn (array|string $set): bool => in_array('required', is_string($set) ? explode('|', $set) : $set, true),
            ));

            expect(array_keys($schema['properties']))->toBe(array_keys($rules))
                ->and($schema['required'] ?? [])->toBe($required);
        }
    }
});

it('the catalogue is documented', function (): void {
    expect(openApiDocument($this->member)['paths']['/'])->toHaveKey('get');
});
