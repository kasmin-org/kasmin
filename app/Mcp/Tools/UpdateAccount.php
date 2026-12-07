<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_account')]
#[Description('Changes an account; only the fields that are sent change. A new group of another type changes the type. System accounts keep their type, and so do accounts with bookings and accounts a membership type, an instalment, a flat rate, a budget, an open document, a bank statement line not matched yet, a SEPA file or an advance names.')]
class UpdateAccount extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/accounting/accounts/{account}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['number', 'money', 'iban', 'default_cost_center']));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'account' => $schema->string()->description('the account: id or exact name or account number')->required(),
            'name' => $schema->string()->description('name'),
            'type' => $schema->string()->description('asset, liability, equity, income or expense: the account goes into the first group of the new type'),
            'group' => $schema->string()->description('group of the chart (list_account_groups): id, or exact name with the type; required for a new account and for a change of the type – without it the answer is 422 with the groups of the type'),
            'number' => $schema->string()->description('account number'),
            'money' => $schema->string()->description('bank or cash (asset accounts only)'),
            'iban' => $schema->string()->description('IBAN of a bank account'),
            'default_cost_center' => $schema->string()->description('standard cost centre: id or exact name'),
            'active' => $schema->boolean()->description('active'),
            'sort' => $schema->integer()->description('place within its group (lower comes first)'),
            'clear' => $schema->array()->items($schema->string())->description('optional fields to empty: number, money, iban, default_cost_center'),
        ];
    }
}
