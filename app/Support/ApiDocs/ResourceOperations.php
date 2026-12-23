<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use App\Data\ResourceListData;
use App\Resources\ResourceContract;
use App\Resources\WritableResource;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Path;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;

/**
 * The catalogue operation, and the paths and operations of each resource.
 *
 * The operations carry no summary, tag or operationId on purpose: the docs page
 * names each one by the first of those it finds, and by its path without them.
 */
final readonly class ResourceOperations
{
    public function __construct(
        private DataSchema $data,
        private RuleSchema $rules,
        private OperationResponses $responses,
        private OperationParameters $parameters,
    ) {}

    public function catalogue(): Operation
    {
        $strings = DataSchema::listOf(new StringType());

        $entry = DataSchema::objectOf([
            'key' => new StringType(),
            'label' => new StringType(),
            'url' => new StringType(),
            'ability' => new StringType(),
            'filters' => $strings,
            'sorts' => $strings,
            'includes' => $strings,
            'write_ability' => new StringType()->nullable(true),
        ]);

        $body = DataSchema::objectOf(['resources' => DataSchema::listOf($entry)]);

        $operation = Operation::make('get');
        $operation->description('Every registered resource, with its URL, abilities, filters, sorts and includes. Any valid token may read it.');

        return $operation
            ->addResponse($this->responses->success(200, 'The catalogue.', DataSchema::schema($body)))
            ->addResponse($this->responses->error(401))
            ->addResponse($this->responses->error(403))
            ->addResponse($this->responses->error(429))
            ->addResponse($this->responses->error(500));
    }

    /**
     * The collection path and the record path of one resource.
     *
     * @return list<Path>
     */
    public function paths(ResourceContract $resource): array
    {
        $key = $resource->key();
        $row = $this->data->reference($resource->dataClass());

        $collection = new Path($key);
        $collection->addOperation($this->index($resource, $row));

        $member = new Path($key.'/{id}');
        $member->addOperation($this->show($resource, $row));

        if ($resource instanceof WritableResource) {
            $collection->addOperation($this->store($resource, $row));
            $member->addOperation($this->update($resource, $row));
            $member->addOperation($this->destroy($resource));
        }

        return [$collection, $member];
    }

    private function index(ResourceContract $resource, Reference $row): Operation
    {
        $envelope = $this->data->object(ResourceListData::class, ['rows' => DataSchema::listOf($row)]);

        $operation = $this->operation('get', 'read', $resource, 'List '.$resource->label().'.')
            ->addParameters($this->parameters->listParameters($resource))
            ->addResponse($this->responses->success(200, 'One page of the list.', DataSchema::schema($envelope)));

        return $this->responses->errors($operation, [422]);
    }

    private function show(ResourceContract $resource, Reference $row): Operation
    {
        $operation = $this->operation('get', 'read', $resource, 'Read one record of '.$resource->label().'.')
            ->addParameters([$this->parameters->id($resource), $this->parameters->includeParameter($resource)])
            ->addResponse($this->responses->success(200, 'The record.', $row));

        return $this->responses->errors($operation, [404]);
    }

    private function store(WritableResource $resource, Reference $row): Operation
    {
        $operation = $this->operation('post', 'write', $resource, 'Create a record of '.$resource->label().'.')
            ->addParameters([$this->parameters->idempotencyKey(config()->boolean('api.idempotency_required'))])
            ->addRequestBodyObject($this->body($this->rules->object($resource->storeRules())))
            ->addResponse($this->responses->success(201, 'The record created.', $row));

        return $this->responses->errors($operation, [400, 409, 422]);
    }

    private function update(WritableResource $resource, Reference $row): Operation
    {
        $operation = $this->operation('patch', 'write', $resource, 'Change a record of '.$resource->label().'.')
            ->addParameters([$this->parameters->id($resource), $this->parameters->idempotencyKey(false)])
            ->addRequestBodyObject($this->body($this->rules->object($resource->updateRules())))
            ->addResponse($this->responses->success(200, 'The record after the change.', $row));

        return $this->responses->errors($operation, [400, 404, 409, 422]);
    }

    private function destroy(WritableResource $resource): Operation
    {
        $operation = $this->operation('delete', 'write', $resource, 'Delete a record of '.$resource->label().'.')
            ->addParameters([$this->parameters->id($resource), $this->parameters->idempotencyKey(false)])
            ->addResponse($this->responses->success(204, 'Deleted.'));

        return $this->responses->errors($operation, [400, 404, 409, 422]);
    }

    private function operation(string $method, string $verb, ResourceContract $resource, string $description): Operation
    {
        $ability = $verb.':'.$resource->key();

        $operation = Operation::make($method);
        $operation->description($description.' Requires the `'.$ability.'` token ability.');

        $operation->setExtensionProperty('required-ability', $ability);

        return $operation;
    }

    private function body(ObjectType $schema): RequestBodyObject
    {
        return RequestBodyObject::make()->setContent('application/json', DataSchema::schema($schema))->required();
    }
}
