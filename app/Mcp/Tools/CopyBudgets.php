<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('copy_budgets')]
#[Description('Takes over the budget of the previous period into a period that has no budget yet: the budgets per account of every cost centre active in it. A period that has a budget is refused (HTTP 422): change it with save_budgets. Refused for a closed period. Only while budgets are used (setting use_budgets); otherwise the answer is HTTP 409.')]
class CopyBudgets extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/periods/{period}/budgets/copy'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->description('the period to take the budget into: id or exact name')->required(),
        ];
    }
}
