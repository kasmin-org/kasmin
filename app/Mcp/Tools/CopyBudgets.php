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
#[Description('Takes over the budget of the previous period into a period: the planned results and budgets per account of every cost centre active in it. It replaces the whole budget of the period. While that overwrites no value (the period has none, or only gets new ones) this happens at once. When values of the period change or go, ask the human first and show them the list: without confirm_overwrite true the answer is HTTP 422 with their number (values) and the list (changes: cost_center, account, old, new; new null for a value that goes) and nothing changes. Refused for a closed period. Only while budgets are used (setting use_budgets); otherwise the answer is HTTP 409.')]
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
            'confirm_overwrite' => $schema->boolean()->description('true to overwrite the values that change (only after the human agreed to the list)'),
        ];
    }
}
