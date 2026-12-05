<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('save_budgets')]
#[Description('Sets budgets of a period: per cost centre either its planned result (income minus costs, negative for a planned loss) or a budget per account (planned income or planned costs of an income or expense account as the income statement shows them, usually positive) - then the planned result is their sum and a different one is refused. Amount 0 removes one; what is not listed stays. A closed period keeps its budget as it was closed: refused (HTTP 422), reopen the period first. Only while budgets are used (setting use_budgets); otherwise the answer is HTTP 409.')]
class SaveBudgets extends ApiTool
{
    public const ENDPOINT = ['PUT', '/accounting/periods/{period}/budgets'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->description('the period: id or exact name')->required(),
            'budgets' => $schema->array()->items($schema->object())->description('objects with cost_center (id or exact name), amount and optionally account (id, exact name or account number of an income or expense account): without account the amount is the planned result (negative for a planned loss), with account the planned amount of the account (costs positive); 0 removes')->required(),
        ];
    }
}
