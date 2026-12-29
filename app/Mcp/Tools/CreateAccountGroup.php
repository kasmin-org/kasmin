<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_account_group')]
#[Description('Creates a group of the chart of accounts under one of the five types, e.g. the group "Events" of the expenses. The name is unique within the type; the group comes last of its type unless sort gives its place. Accounts are put into it with create_account or update_account (group) or with update_account_group (accounts).')]
class CreateAccountGroup extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/account-groups'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description('asset, liability, equity, income or expense')->required(),
            'name' => $schema->string()->description('name, unique within the type')->required(),
            'sort' => $schema->integer()->description('place among the groups of the type (lower comes first)'),
        ];
    }
}
