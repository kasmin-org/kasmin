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

#[Name('remove_group_role')]
#[Description('Takes a role from a group; all its members lose the rights of the role at once (unless they have it otherwise). A token for AI assistants needs the permission approvals:decide in addition to roles:write (in the REST API as well). Ask the human first.')]
#[IsDestructive]
class RemoveGroupRole extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/groups/{group}/roles/{assignment}'];

    protected string $scope = 'roles:write';

    protected array $alsoNeeds = ['approvals:decide'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['assignment' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->integer()->description('id of the group, see list_groups')->required(),
            'id' => $schema->integer()->description('id of the assignment from list_group_roles')->required(),
        ];
    }
}
