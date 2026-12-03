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

#[Name('delete_group')]
#[Description('Deletes a group; its members leave it and groups with the rule "is in group" follow at once. If custom fields or person forms are only for this group, the answer is an error 409 that names them ("last": they would apply to everybody afterwards) – show it to the human and call again with confirm=true only when the human agrees. Ask the human first.')]
#[IsDestructive]
class DeleteGroup extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/groups/{group}'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['group' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('group id')->required(),
            'confirm' => $schema->boolean()->description('true: delete although custom fields or forms are only for this group (it drops out of their setting)'),
        ];
    }
}
