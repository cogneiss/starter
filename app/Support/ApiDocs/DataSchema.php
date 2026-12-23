<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use BackedEnum;
use DateTimeInterface;
use Dedoc\Scramble\Support\Generator\Components;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\BooleanType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\MixedType;
use Dedoc\Scramble\Support\Generator\Types\NumberType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\Types\Type;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\DataConfig;
use Spatie\LaravelData\Support\DataProperty;
use Spatie\LaravelData\Support\Types\NamedType;

/**
 * A Data class as an OpenAPI schema, read from the metadata laravel-data keeps
 * about it, so the documented row is the row the API sends.
 *
 * A property that is not always sent (lazy or Optional) is named in the
 * description instead of listed as a property.
 *
 * Known limit: a Data class that overrides `transform()` or adds `with()` data
 * is documented by its properties alone. A custom transformer is not read.
 */
final readonly class DataSchema
{
    public function __construct(private Components $components, private DataConfig $config) {}

    /**
     * Scramble declares no return type on the two builders below.
     */
    public static function schema(Type $type): Schema
    {
        $schema = Schema::fromType($type);
        assert($schema instanceof Schema);

        return $schema;
    }

    public static function listOf(Type $items): ArrayType
    {
        $list = new ArrayType();
        $list->setItems($items);

        return $list;
    }

    /**
     * @param  array<string, Type>  $properties
     */
    public static function objectOf(array $properties): ObjectType
    {
        $object = new ObjectType();

        foreach ($properties as $name => $type) {
            $object->addProperty($name, $type);
        }

        return $object;
    }

    /**
     * The class as a named component, built the first time it is asked for.
     *
     * @param  class-string<Data>  $class
     */
    public function reference(string $class): Reference
    {
        if (! $this->components->hasSchema($class)) {
            // The empty entry first, so a class that contains itself ends here.
            $this->components->addSchema($class, self::schema(new ObjectType()));
            $this->components->addSchema($class, self::schema($this->object($class)));
        }

        return new Reference('schemas', $class, $this->components);
    }

    /**
     * @param  class-string<Data>  $class
     * @param  array<string, Type>  $overrides  Schemas for properties the class alone cannot type.
     */
    public function object(string $class, array $overrides = []): ObjectType
    {
        $object = new ObjectType();
        $names = [];
        $conditional = [];

        foreach ($this->config->getDataClass($class)->properties as $property) {
            if ($property->hidden) {
                continue;
            }

            $name = $property->outputMappedName ?? $property->name;

            if ($property->type->isOptional || $property->type->lazyType !== null || $property->autoLazy !== null) {
                $conditional[] = $name;

                continue;
            }

            $object->addProperty($name, $overrides[$name] ?? $this->property($property));
            $names[] = $name;
        }

        if ($conditional !== []) {
            $object->setDescription('Sent only when it was loaded: '.implode(', ', $conditional).'.');
        }

        $object->setRequired($names);

        return $object;
    }

    private function property(DataProperty $property): Type
    {
        $type = $property->type;
        $item = $type->iterableItemType;

        $schema = match (true) {
            $type->dataClass !== null && $type->kind->isDataCollectable() => self::listOf($this->reference($this->dataClass($type->dataClass))),
            $type->dataClass !== null => $this->reference($this->dataClass($type->dataClass)),
            // A list only: a string-keyed map is sent as `[]` when empty.
            $item !== null && $type->iterableKeyType !== 'string' => self::listOf($this->named($item)),
            $type->type instanceof NamedType => $this->named($type->type->name),
            // Known limit: a union is documented as any value.
            default => new MixedType(),
        };

        if ($type->isNullable) {
            $schema->nullable(true);
        }

        return $schema;
    }

    /**
     * @return class-string<Data>
     */
    private function dataClass(string $class): string
    {
        assert(is_subclass_of($class, Data::class));

        return $class;
    }

    private function named(string $name): Type
    {
        return match (true) {
            $name === 'string' => new StringType(),
            $name === 'int' => new IntegerType(),
            $name === 'float' => new NumberType(),
            $name === 'bool' => new BooleanType(),
            is_subclass_of($name, BackedEnum::class) => $this->enum($name),
            is_a($name, DateTimeInterface::class, true) => new StringType()->format('date-time'),
            // Known limit: an array with no item type, a map, `mixed` and any
            // other class are documented as any value.
            default => new MixedType(),
        };
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     */
    private function enum(string $enum): Type
    {
        $values = array_column($enum::cases(), 'value');

        return (is_int($values[0] ?? null) ? new IntegerType() : new StringType())->enum($values);
    }
}
