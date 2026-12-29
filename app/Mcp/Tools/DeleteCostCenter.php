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

#[Name('delete_cost_center')]
#[Description('Deletes a cost centre. Bookings are never deleted: whatever names it (bookings, budgets, documents) moves to move_to, needed as soon as anything does. Not possible for the standard one, while it receives an allocation in an open period or with bookings in closed periods. Show the human what happens and ask first.')]
#[IsDestructive]
class DeleteCostCenter extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/accounting/cost-centers/{center}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['center' => 'cost_center']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'cost_center' => $schema->string()->description('the cost centre: id or exact name')->required(),
            'move_to' => $schema->string()->description('cost centre that gets the bookings: id or exact name'),
        ];
    }
}
