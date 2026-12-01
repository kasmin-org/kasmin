<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_person_field_section')]
#[Description('Renames a section of custom fields or changes its place in the order (id or exact name).')]
class UpdatePersonFieldSection extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/person-field-sections/{section}'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'section'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'section' => $schema->string()->description('id or exact name of the section, see list_person_field_sections')->required(),
            'name' => $schema->string()->description('heading, unique among the sections'),
            'sort' => $schema->integer()->description('order of the sections (lower first)'),
        ];
    }
}
