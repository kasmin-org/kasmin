<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_account_group')]
#[Description('Changes a group of the chart of accounts: its name, its place among the groups of its type (sort) or the order of its accounts (accounts: all accounts of the group in the new order; an account of another group of the same type moves into it, one of another type is refused). The type of a group never changes.')]
class UpdateAccountGroup extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/accounting/account-groups/{group}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->string()->description('the group: id or exact name (the id where two types have a group of that name)')->required(),
            'name' => $schema->string()->description('new name, unique within the type'),
            'sort' => $schema->integer()->description('place among the groups of the type (lower comes first)'),
            'accounts' => $schema->array()->items($schema->string())->description('the accounts of the group in their new order: ids, exact names or account numbers'),
        ];
    }
}
