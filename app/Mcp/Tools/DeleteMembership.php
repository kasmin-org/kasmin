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

#[Name('delete_membership')]
#[Description('Deletes a membership that was entered by mistake; it disappears from the history. To end a membership use update_membership with ends_on instead. Ask the human first.')]
#[IsDestructive]
class DeleteMembership extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/people/{person}/memberships/{membership}'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['membership' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
            'id' => $schema->integer()->description('membership id from list_memberships')->required(),
        ];
    }
}
