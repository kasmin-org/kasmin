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

#[Name('list_account_groups')]
#[Description('Lists the groups of the chart of accounts in its order (per type: asset, liability, equity, income, expense), each with its accounts in order. With a period also the balance of every account and the total of every group for that period, as the overview of the chart shows them.')]
#[IsReadOnly]
class ListAccountGroups extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/account-groups'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description('only the groups of this type: asset, liability, equity, income or expense'),
            'period' => $schema->string()->description('a period (id or exact name): with the balances of the accounts and the totals of the groups'),
        ];
    }
}
