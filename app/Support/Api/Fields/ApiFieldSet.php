<?php

namespace App\Support\Api\Fields;

use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\BooleanType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\NumberType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\Types\Type as OpenApiType;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The one description of the fields a resource takes when it is created and when it is changed. The REST OpenAPI document
 * (attribute ApiFields on the controller method) and the MCP tools (schema()) both read it, so the two cannot differ.
 *
 * An entry: type (string, integer, number, boolean, array of integers = integers, array), description, optional enum,
 * create (required when creating), update (required when changing), only (create or update: the field exists for that one only).
 *
 * @phpstan-type Field array{type: string, description: string, enum?: list<string>, create?: bool, update?: bool, only?: string}
 */
abstract class ApiFieldSet
{
    /** @return array<string, Field> */
    abstract public static function fields(): array;

    /**
     * The fields for the MCP schema.
     *
     * @return array<string, Type>
     */
    public static function mcp(JsonSchema $schema, bool $create): array
    {
        $out = [];
        foreach (self::applicable($create) as $name => $field) {
            $type = match ($field['type']) {
                'integer' => $schema->integer(),
                'number' => $schema->number(),
                'boolean' => $schema->boolean(),
                'integers' => $schema->array()->items($schema->integer()),
                'array' => $schema->array(),
                default => $schema->string(),
            };
            if (isset($field['enum'])) {
                $type = $schema->string()->enum($field['enum']);
            }
            $type = $type->description($field['description']);
            if ($field[$create ? 'create' : 'update'] ?? false) {
                $type = $type->required();
            }
            $out[$name] = $type;
        }

        return $out;
    }

    /** The fields for the request body of the OpenAPI document. */
    public static function openApi(bool $create): Schema
    {
        $object = new ObjectType;
        $required = [];
        foreach (self::applicable($create) as $name => $field) {
            $type = match ($field['type']) {
                'integer' => new IntegerType,
                'number' => new NumberType,
                'boolean' => new BooleanType,
                'integers', 'array' => self::arrayOf($field['type']),
                default => new StringType,
            };
            if (isset($field['enum'])) {
                $type->enum = $field['enum'];
            }
            $type->setDescription($field['description']);
            $object->addProperty($name, $type);
            if ($field[$create ? 'create' : 'update'] ?? false) {
                $required[] = $name;
            }
        }

        $object->setRequired($required);

        /** @var Schema $schema */
        $schema = Schema::fromType($object);

        return $schema;
    }

    private static function arrayOf(string $kind): OpenApiType
    {
        $array = new ArrayType;
        if ($kind === 'integers') {
            $array->setItems(new IntegerType);
        }

        return $array;
    }

    /** @return array<string, Field> */
    private static function applicable(bool $create): array
    {
        return array_filter(static::fields(), fn (array $field): bool => ($field['only'] ?? ($create ? 'create' : 'update')) === ($create ? 'create' : 'update'));
    }
}
