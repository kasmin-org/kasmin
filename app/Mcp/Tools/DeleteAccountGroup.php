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

#[Name('delete_account_group')]
#[Description('Deletes an empty group of the chart of accounts. Refused while it holds accounts (move them into another group first) and for the last group of a type. Ask the human first.')]
#[IsDestructive]
class DeleteAccountGroup extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/accounting/account-groups/{group}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->string()->description('the group: id or exact name')->required(),
        ];
    }
}
