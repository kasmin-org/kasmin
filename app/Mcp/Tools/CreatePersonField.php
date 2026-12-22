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

#[Name('create_person_field')]
#[Description('Creates a custom field of people. Values are not encrypted: confidential data such as health data belong into a form with confidential questions, never into a custom field. Show the human the field before creating it.')]
class CreatePersonField extends ApiTool
{
    public const ENDPOINT = ['POST', '/person-fields'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return PersonFieldFields::mcp($schema, create: true);
    }
}
