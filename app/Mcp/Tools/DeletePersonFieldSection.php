<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_person_field_section')]
#[Description('Deletes a section of custom fields (id or exact name). Its fields and their values stay; they are shown under "More details" afterwards.')]
#[IsDestructive]
class DeletePersonFieldSection extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/person-field-sections/{section}'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'section'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'section' => $schema->string()->description('id or exact name of the section')->required(),
        ];
    }
}
