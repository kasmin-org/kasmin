<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_account')]
#[Description('Creates an account of the chart of accounts. The name is required, and the type or the group (the account gets the type of its group; without a group the answer is 422 with the groups of the type to choose from); only asset accounts can be bank or cash accounts, only bank accounts have an IBAN, only income and expense accounts a standard cost centre.')]
class CreateAccount extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/accounts'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('unique name')->required(),
            'type' => $schema->string()->description('asset, liability, equity, income or expense (needed without a group)'),
            'group' => $schema->string()->description('group of the chart (list_account_groups): id, or exact name with the type; required for a new account and for a change of the type – without it the answer is 422 with the groups of the type'),
            'number' => $schema->string()->description('account number (optional)'),
            'money' => $schema->string()->description('bank or cash (asset accounts only)'),
            'iban' => $schema->string()->description('IBAN of a bank account'),
            'default_cost_center' => $schema->string()->description('standard cost centre (income and expense accounts): id or exact name'),
            'active' => $schema->boolean()->description('active (default true); inactive accounts cannot be booked on'),
            'sort' => $schema->integer()->description('place within its group (lower comes first); without it the account comes last'),
        ];
    }
}
