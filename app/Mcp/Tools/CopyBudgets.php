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

#[Name('copy_budgets')]
#[Description('Takes over the budget of the previous period into a period: the planned results and budgets per account of every cost centre active in it. While the period has no budget this happens at once. When it has values already, ask the human first: without confirm_overwrite true the answer is HTTP 422 with their number (values) and nothing changes; with it the whole budget of the period is replaced. Refused for a closed period. Only while budgets are used (setting use_budgets); otherwise the answer is HTTP 409.')]
#[IsDestructive]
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
            'confirm_overwrite' => $schema->boolean()->description('true to replace the budget values the period already has (only after the human agreed)'),
        ];
    }
}
