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

#[Name('assign_group_role')]
#[Description('Gives a group kept by hand a role: everybody who is a member of the group has the rights of the role while they are a member, and members of a role for the admin interface get a login. Groups by rules or with a waitlist and the role administrator are always refused. A token for AI assistants needs the permission approvals:decide in addition to roles:write (in the REST API as well). Never give a role on your own: show the human the group, its members and the role and ask first.')]
#[IsDestructive]
class AssignGroupRole extends ApiTool
{
    public const ENDPOINT = ['POST', '/groups/{group}/roles'];

    protected string $scope = 'roles:write';

    protected array $alsoNeeds = ['approvals:decide'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->integer()->description('id of the group, see list_groups')->required(),
            'role' => $schema->string()->description('id or exact name of the role, see list_roles')->required(),
            'event' => $schema->string()->description('event id, only for roles that count for the own events'),
        ];
    }
}
