<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\Type;
use Dedoc\Scramble\Support\Generator\Types\UnknownType;
use Dedoc\Scramble\Support\RuleTransforming\RuleSetToSchemaTransformer;

/**
 * A resource's validation rules as a request body schema. Scramble's own
 * converter types each field; which fields are required is read off the rules.
 *
 * Known limit: a dotted key (`address.city`) is documented as a field of that
 * name, not as a nested object.
 */
final readonly class RuleSchema
{
    public function __construct(private RuleSetToSchemaTransformer $transformer) {}

    /**
     * @param  array<string, array<mixed>|string>  $rules
     */
    public function object(array $rules): ObjectType
    {
        $object = new ObjectType();
        $required = [];

        foreach ($rules as $field => $set) {
            $set = is_string($set) ? explode('|', $set) : $set;

            // Through the container: Scramble types the argument with an alias
            // (`RuleSet`) that it declares nowhere PHPStan can read.
            $type = app()->call($this->transformer->transform(...), [
                'rules' => $set,
                'initialType' => new UnknownType(),
                'context' => null,
            ]);
            assert($type instanceof Type);

            $object->addProperty($field, $type);

            if (in_array('required', $set, true)) {
                $required[] = $field;
            }
        }

        $object->setRequired($required);

        return $object;
    }
}
