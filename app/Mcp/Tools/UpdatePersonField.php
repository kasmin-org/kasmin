<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use App\Support\Api\Fields\PersonFieldFields;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_person_field')]
#[Description('Changes a custom field of people (id or exact name); only the settings that are sent change. Changing who sees or edits a field changes who sees the values of every person.')]
class UpdatePersonField extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/person-fields/{field}'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->argsWithClear($request, ['help', 'number_format', 'section']), 'field'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'field' => $schema->string()->description('id or exact name of the field, see list_person_fields')->required(),
        ] + PersonFieldFields::mcp($schema, create: false) + [
            'clear' => $schema->array()->items($schema->string())->description('names of settings to empty: help, number_format, section (then shown under "More details")'),
        ];
    }
}
