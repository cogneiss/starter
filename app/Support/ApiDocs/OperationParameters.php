<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use App\Enums\FilterType;
use App\Resources\ResourceContract;
use App\Support\ResourceFilter;
use App\Support\ResourceQuery;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\NumberType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\Types\Type;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

/**
 * The path, query and header parameters of an `/api/v1` operation.
 */
final readonly class OperationParameters
{
    /**
     * @return list<Parameter>
     */
    public function listParameters(ResourceContract $resource): array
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

    public function id(ResourceContract $resource): Parameter
    {
        $type = new StringType();

        if (in_array(HasUuids::class, class_uses_recursive($resource->model()), true)) {
            $type->format('uuid');
        }

        return $this->parameter('id', 'path', $type);
    }

    public function includeParameter(ResourceContract $resource): Parameter
    {
        $items = new StringType()->enum($resource->includes());

        return $this->parameter('include', 'query', DataSchema::listOf($items), 'Relations to embed, comma separated.')
            ->setStyle('form')
            ->setExplode(false);
    }

    public function idempotencyKey(bool $required): Parameter
    {
        $key = new StringType();
        $key->setMin(1);
        $key->setMax(255);

        $parameter = $this->parameter('Idempotency-Key', 'header', $key, 'A retry with the same key and body gets the first answer back instead of writing twice.');
        $parameter->required($required);

        return $parameter;
    }

    private function parameter(string $name, string $in, Type $type, string $description = ''): Parameter
    {
        $parameter = Parameter::make($name, $in)->setSchema(DataSchema::schema($type));
        $parameter->description($description);

        return $parameter;
    }

    private function perDescription(): string
    {
        $sizes = ResourceQuery::PER_OPTIONS;

        return 'Rows per page: '.implode(', ', $sizes).'. Another value is rounded down to one of these, and a value below '.$sizes[0].' becomes '.$sizes[0].'.';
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

        return $this->parameter($name, 'query', DataSchema::objectOf([$low => $edge(), $high => $edge()]))
            ->setStyle('deepObject')
            ->setExplode(true);
    }
}
