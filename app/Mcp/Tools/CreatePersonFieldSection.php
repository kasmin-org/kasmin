<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_person_field_section')]
#[Description('Creates a section of custom fields: a heading under which the person page and the portal show its fields (e.g. "For the camp" with car and driving licence). Put fields into it with update_person_field (section).')]
class CreatePersonFieldSection extends ApiTool
{
    public const ENDPOINT = ['POST', '/person-field-sections'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('heading, unique among the sections')->required(),
            'sort' => $schema->integer()->description('order of the sections (lower first)'),
        ];
    }
}
