<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_group_roles')]
#[Description('The roles of a group kept by hand: everybody who is a member of the group today has them, optionally only for one event.')]
#[IsReadOnly]
class ListGroupRoles extends ApiTool
{
    public const ENDPOINT = ['GET', '/groups/{group}/roles'];

    protected string $scope = 'people:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->integer()->description('id of the group, see list_groups')->required(),
        ];
    }
}
