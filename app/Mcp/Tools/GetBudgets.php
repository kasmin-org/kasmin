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

#[Name('get_budgets')]
#[Description('The budget of a period per cost centre: amount is the planned result (income minus costs, negative for a planned loss); per_account says whether it is the sum of the budgets per account, listed in accounts with the planned amount of each account as the income statement shows it (income and costs positive). The reports cost_centers and budget compare the plan with what was booked. Only while budgets are used (setting use_budgets); otherwise the answer is HTTP 409.')]
#[IsReadOnly]
class GetBudgets extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/periods/{period}/budgets'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->description('the period: id or exact name')->required(),
        ];
    }
}
