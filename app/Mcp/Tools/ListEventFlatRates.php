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

#[Name('list_event_flat_rates')]
#[Description('The flat rates of an event (e.g. mileage per km, an extra night, meals per day): name, amount per unit, unit, expense account and cost centre, and who has which rate already (the expense claims made from it with quantity and status).')]
#[IsReadOnly]
class ListEventFlatRates extends ApiTool
{
    public const ENDPOINT = ['GET', '/events/{event}/flat-rates'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
        ];
    }
}
