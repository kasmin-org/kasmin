<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_expense_claim')]
#[Description('Changes account, cost centre or event of an expense claim that is submitted and not decided yet; only what is given changes. A claim of an event books on the cost centre of the series of the event. Nothing is booked yet: the approval reads the values.')]
class UpdateExpenseClaim extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/expense-claims/{claim}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['event']), ['claim' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('expense claim id from list_expense_claims')->required(),
            'account' => $schema->integer()->description('id of the expense account'),
            'cost_center' => $schema->integer()->description('id of the cost centre (only while cost centres are used)'),
            'event' => $schema->string()->description('public id of the event the claim is for'),
            'clear' => $schema->array()->items($schema->string())->description('names of fields to empty: event (the claim is for no event)'),
        ];
    }
}
