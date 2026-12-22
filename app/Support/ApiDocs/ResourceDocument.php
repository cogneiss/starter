<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use App\Data\ResourceListData;
use App\Enums\FilterType;
use App\Resources\ResourceContract;
use App\Resources\ResourceRegistry;
use App\Resources\WritableResource;
use App\Support\ResourceFilter;
use App\Support\ResourceQuery;
use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\Header;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Path;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\HttpSecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\NumberType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\Types\Type;
use Dedoc\Scramble\Support\Generator\TypeTransformer;
use Dedoc\Scramble\Support\RuleTransforming\RuleSetToSchemaTransformer;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\LaravelData\Support\DataConfig;

/**
 * Writes `/api/v1` into the OpenAPI document from the resource registry. The
 * routes are generic (`{resource}`), so they are excluded from Scramble's
 * inference and every registered resource is described here instead.
 *
 * The operations carry no summary, tag or operationId on purpose: the docs page
 * names each one by the first of those it finds, and by its path without them.
 */
final readonly class ResourceDocument implements DocumentTransformer
{
    private const array ERRORS = [
        400 => 'The Idempotency-Key header is missing or longer than 255 characters.',
        401 => 'No token, or a token that is revoked or expired.',
        403 => 'The token lacks the ability, or the request is refused. `code` may be `plan_feature_unavailable`.',
        404 => "No such record in the token's organization.",
        409 => 'A request with this Idempotency-Key is still being processed.',
        422 => 'The input is refused. `errors` names the fields; `code` may be `seat_limit_reached`.',
        429 => 'Too many requests.',
        500 => 'Something went wrong. `reference` identifies the error report.',
    ];

    private const string REUSED_KEY = 'An Idempotency-Key reused with a different request is also a 422, with `message` and no `errors`.';

    public function __construct(private TypeTransformer $typeTransformer) {}

    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        $data = new DataSchema($document->components, resolve(DataConfig::class));
        $rules = new RuleSchema(new RuleSetToSchemaTransformer($this->typeTransformer, $context->config->ruleTransformers));
        $error = $document->components->addSchema('Error', DataSchema::schema($this->errorSchema()));

        $document->secure(new HttpSecurityScheme('bearer')->as('bearer'));

        $root = new Path('');
        $root->addOperation($this->catalogue($error));

        $document->addPath($root);

        foreach (resolve(ResourceRegistry::class)->all() as $resource) {
            $this->addResource($document, $resource, $data, $rules, $error);
        }
    }

    private function addResource(OpenApi $document, ResourceContract $resource, DataSchema $data, RuleSchema $rules, Reference $error): void
    {
        $key = $resource->key();
        $row = $data->reference($resource->dataClass());

        $collection = new Path($key);
        $collection->addOperation($this->index($resource, $data, $row, $error));

        $member = new Path($key.'/{id}');
        $member->addOperation($this->show($resource, $row, $error));

        if ($resource instanceof WritableResource) {
            $collection->addOperation($this->store($resource, $rules, $row, $error));
            $member->addOperation($this->update($resource, $rules, $row, $error));
            $member->addOperation($this->destroy($resource, $error));
        }

        $document->addPath($collection);
        $document->addPath($member);
    }

    private function catalogue(Reference $error): Operation
    {
        $strings = DataSchema::listOf(new StringType());

        $entry = $this->object([
            'key' => new StringType(),
            'label' => new StringType(),
            'url' => new StringType(),
            'ability' => new StringType(),
            'filters' => $strings,
            'sorts' => $strings,
            'includes' => $strings,
            'write_ability' => new StringType()->nullable(true),
        ]);

        $body = $this->object(['resources' => DataSchema::listOf($entry)]);

        $operation = Operation::make('get');
        $operation->description('Every registered resource, with its URL, abilities, filters, sorts and includes. Any valid token may read it.');

        return $operation
            ->addResponse($this->success(200, 'The catalogue.', DataSchema::schema($body)))
            ->addResponse($this->error(401, $error))
            ->addResponse($this->error(403, $error))
            ->addResponse($this->error(429, $error))
            ->addResponse($this->error(500, $error));
    }

    private function index(ResourceContract $resource, DataSchema $data, Reference $row, Reference $error): Operation
    {
        $envelope = $data->object(ResourceListData::class, ['rows' => DataSchema::listOf($row)]);

        $operation = $this->operation('get', 'read', $resource, 'List '.$resource->label().'.')
            ->addParameters($this->listParameters($resource))
            ->addResponse($this->success(200, 'One page of the list.', DataSchema::schema($envelope)));

        return $this->errors($operation, $error, [422]);
    }

    private function show(ResourceContract $resource, Reference $row, Reference $error): Operation
    {
        $operation = $this->operation('get', 'read', $resource, 'Read one record of '.$resource->label().'.')
            ->addParameters([$this->id($resource), $this->includeParameter($resource)])
            ->addResponse($this->success(200, 'The record.', $row));

        return $this->errors($operation, $error, [404]);
    }

    private function store(WritableResource $resource, RuleSchema $rules, Reference $row, Reference $error): Operation
    {
        $operation = $this->operation('post', 'write', $resource, 'Create a record of '.$resource->label().'.')
            ->addParameters([$this->idempotencyKey(config()->boolean('api.idempotency_required'))])
            ->addRequestBodyObject($this->body($rules->object($resource->storeRules())))
            ->addResponse($this->success(201, 'The record created.', $row));

        return $this->errors($operation, $error, [400, 409, 422]);
    }

    private function update(WritableResource $resource, RuleSchema $rules, Reference $row, Reference $error): Operation
    {
        $operation = $this->operation('patch', 'write', $resource, 'Change a record of '.$resource->label().'.')
            ->addParameters([$this->id($resource), $this->idempotencyKey(false)])
            ->addRequestBodyObject($this->body($rules->object($resource->updateRules())))
            ->addResponse($this->success(200, 'The record after the change.', $row));

        return $this->errors($operation, $error, [400, 404, 409, 422]);
    }

    private function destroy(WritableResource $resource, Reference $error): Operation
    {
        $operation = $this->operation('delete', 'write', $resource, 'Delete a record of '.$resource->label().'.')
            ->addParameters([$this->id($resource), $this->idempotencyKey(false)])
            ->addResponse($this->success(204, 'Deleted.'));

        return $this->errors($operation, $error, [400, 404, 409, 422]);
    }

    private function operation(string $method, string $verb, ResourceContract $resource, string $description): Operation
    {
        $ability = $verb.':'.$resource->key();

        $operation = Operation::make($method);
        $operation->description($description.' Requires the `'.$ability.'` token ability.');

        $operation->setExtensionProperty('required-ability', $ability);

        return $operation;
    }

    /**
     * The errors every operation can answer, plus the ones named.
     *
     * @param  list<int>  $also
     */
    private function errors(Operation $operation, Reference $error, array $also): Operation
    {
        $statuses = [401, 403, 429, 500, ...$also];
        sort($statuses);

        foreach ($statuses as $status) {
            $response = $this->error($status, $error);

            if ($status === 422 && $operation->method !== 'get') {
                $response->setDescription(self::ERRORS[422].' '.self::REUSED_KEY);
            }

            $operation->addResponse($response);
        }

        return $operation;
    }

    private function error(int $status, Reference $error): Response
    {
        $response = Response::make($status)
            ->setDescription(self::ERRORS[$status])
            ->setContent('application/json', $error);

        if ($status === 429) {
            $response->addHeader('Retry-After', $this->header('Seconds to wait before trying again.'));
        }

        return $response;
    }

    /**
     * @param  array<string, Type>  $properties
     */
    private function object(array $properties): ObjectType
    {
        $object = new ObjectType();

        foreach ($properties as $name => $type) {
            $object->addProperty($name, $type);
        }

        return $object;
    }

    private function errorSchema(): ObjectType
    {
        $fields = new ObjectType();
        $fields->additionalProperties(DataSchema::listOf(new StringType()));

        $error = $this->object([
            'message' => new StringType(),
            'reference' => new StringType()->nullable(true),
            'code' => new StringType(),
            'errors' => $fields,
        ]);
        $error->setRequired(['message']);

        return $error;
    }

    private function success(int $status, string $description, Schema|Reference|null $schema = null): Response
    {
        $response = Response::make($status)
            ->setDescription($description)
            ->addHeader('X-RateLimit-Limit', $this->header('Requests allowed per minute.'))
            ->addHeader('X-RateLimit-Remaining', $this->header('Requests left in this window.'))
            ->addHeader('X-RateLimit-Reset', $this->header('Unix time at which the window resets.'));

        return $schema === null ? $response : $response->setContent('application/json', $schema);
    }

    private function header(string $description): Header
    {
        return new Header(description: $description, schema: DataSchema::schema(new IntegerType()));
    }

    private function body(ObjectType $schema): RequestBodyObject
    {
        return RequestBodyObject::make()->setContent('application/json', DataSchema::schema($schema))->required();
    }

    private function parameter(string $name, string $in, Type $type, string $description = ''): Parameter
    {
        $parameter = Parameter::make($name, $in)->setSchema(DataSchema::schema($type));
        $parameter->description($description);

        return $parameter;
    }

    private function id(ResourceContract $resource): Parameter
    {
        $type = new StringType();

        if (in_array(HasUuids::class, class_uses_recursive($resource->model()), true)) {
            $type->format('uuid');
        }

        return $this->parameter('id', 'path', $type);
    }

    private function idempotencyKey(bool $required): Parameter
    {
        $key = new StringType();
        $key->setMin(1);
        $key->setMax(255);

        $parameter = $this->parameter('Idempotency-Key', 'header', $key, 'A retry with the same key and body gets the first answer back instead of writing twice.');
        $parameter->required($required);

        return $parameter;
    }

    /**
     * @return list<Parameter>
     */
    private function listParameters(ResourceContract $resource): array
    {
        $page = new IntegerType();
        $page->setMin(1);

        $per = new IntegerType();
        $per->setMin(1);
        $per->setMax(100);

        $parameters = [
            $this->parameter('q', 'query', new StringType(), 'Search term.'),
            $this->parameter('sort', 'query', new StringType()->enum($resource->sortable())),
            $this->parameter('dir', 'query', new StringType()->enum(['asc', 'desc'])),
            $this->parameter('page', 'query', $page),
            $this->parameter('per', 'query', $per, $this->perDescription()),
            $this->includeParameter($resource),
        ];

        foreach ($resource->filters() as $filter) {
            $parameters[] = $this->filterParameter($filter);
        }

        return $parameters;
    }

    private function perDescription(): string
    {
        $sizes = ResourceQuery::PER_OPTIONS;

        return 'Rows per page: '.implode(', ', $sizes).'. Another value is rounded down to one of these, and a value below '.$sizes[0].' becomes '.$sizes[0].'.';
    }

    private function includeParameter(ResourceContract $resource): Parameter
    {
        $items = new StringType()->enum($resource->includes());

        return $this->parameter('include', 'query', DataSchema::listOf($items), 'Relations to embed, comma separated.')
            ->setStyle('form')
            ->setExplode(false);
    }

    /**
     * The values a filter accepts differ per organization (role names, member
     * ids), so only the shape is documented.
     */
    private function filterParameter(ResourceFilter $filter): Parameter
    {
        $name = 'f['.$filter->key.']';

        return match ($filter->type) {
            FilterType::Select => $this->parameter($name, 'query', new StringType()),
            FilterType::MultiSelect => $this->parameter($name.'[]', 'query', DataSchema::listOf(new StringType()), 'Repeat the parameter for each value.')
                ->setStyle('form')
                ->setExplode(true),
            FilterType::Boolean => $this->parameter($name, 'query', new StringType()->enum(['1', '0', 'true', 'false'])),
            FilterType::Range, FilterType::DateRange => $this->boundsParameter($name, $filter->type === FilterType::DateRange),
        };
    }

    private function boundsParameter(string $name, bool $dates): Parameter
    {
        [$low, $high] = $dates ? ['from', 'to'] : ['min', 'max'];
        $edge = fn (): Type => $dates ? new StringType()->format('date') : new NumberType();

        return $this->parameter($name, 'query', $this->object([$low => $edge(), $high => $edge()]))
            ->setStyle('deepObject')
            ->setExplode(true);
    }
}
