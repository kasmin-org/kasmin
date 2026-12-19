<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_person_form')]
#[Description('Saves a new version of a form of a person with the given values; values that are not sent stay. The legal guardians have to confirm the new version in the portal. Confidential fields (health and safety data) need the permission health:write and need the switch "Health and safety data" of the token, and are refused while the organisation does not allow AI processing of all data.')]
class UpdatePersonForm extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/people/{person}/forms/{form}'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['person' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('person id')->required(),
            'form' => $schema->string()->description('id or exact name of the form, see list_forms')->required(),
            'values' => $schema->object()->description('field => value; a field is named by its key or its id from list_forms. A choice: its id (a number) or exact label, with its text as {option, text}, several as a list; a year since birth: 2019 or a choice')->required(),
        ];
    }
}
