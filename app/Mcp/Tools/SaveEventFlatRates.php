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

#[Name('save_event_flat_rates')]
#[Description('Replaces the flat rates of an event, in the order sent: a rate with id is changed, one without is new, and rates that are not listed are deleted (refused while somebody has the rate) - send all rates of list_event_flat_rates that should stay. A change counts for the next assignments only. Show the human the list and ask first.')]
#[IsDestructive]
class SaveEventFlatRates extends ApiTool
{
    public const ENDPOINT = ['PUT', '/events/{event}/flat-rates'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
            'rates' => $schema->array()->items($schema->object())->description('all rates: objects with id (only for an existing rate), name (unique in the event), amount (euro per unit), unit (a standard unit km, day, night, hour or piece, any other text up to 30 characters such as meal, or empty for a fixed amount without a quantity), account (expense account id or exact name; default other expenses) and cost_center (id or exact name; default the cost centre of the event)')->required(),
        ];
    }
}
