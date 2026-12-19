<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('set_person_field_values')]
#[Description('Sets values of custom fields of one person: values is an object of field id or exact name => value (text; number; date YYYY-MM-DD; a choice by its id – a number – or its exact label, with its text as {option, text}; a list for several choices; null empties a field that is not required). All are checked first; nothing is stored when one is wrong.')]
class SetPersonFieldValues extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/people/{person}/fields'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint(['id' => $request->get('id'), 'values' => (array) ($request->get('values') ?? [])], ['person' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('person id')->required(),
            'values' => $schema->object()->description('field id or exact name => value')->required(),
        ];
    }
}
