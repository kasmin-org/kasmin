<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('change_expense_claims')]
#[Description('Changes account, cost centre or event of many expense claims at once (at most 500), as "Change several" in the list of expense claims; only what is given changes. Claims that are decided already stay as they are and are named per reason. Books nothing: the approval reads the values. Call it with dry_run true first and show the human the result.')]
class ChangeExpenseClaims extends ApiTool
{
    public const ENDPOINT = ['POST', '/expense-claims/change'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['event']));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'claims' => $schema->array()->items($schema->integer())->description('ids of the expense claims (from list_expense_claims), at most 500')->required(),
            'account' => $schema->integer()->description('id of the expense account'),
            'cost_center' => $schema->integer()->description('id of the cost centre (only while cost centres are used)'),
            'event' => $schema->string()->description('public id of the event the claims are for'),
            'clear' => $schema->array()->items($schema->string())->description('names of fields to empty: event (the claims are for no event)'),
            'dry_run' => $schema->boolean()->description('true: only what would change, nothing is changed'),
        ];
    }
}
