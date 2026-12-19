<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('set_participation_bus')]
#[Description('Whether a person has a seat on the bus of an event, for both journeys together. Everybody who takes part has one until it is set to false; how somebody comes otherwise is not recorded. Only for an event with a booked bus (bus_seats).')]
class SetParticipationBus extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/participations/{participation}'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['participation' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('participation id from list_participants')->required(),
            'bus' => $schema->boolean()->description('true: has a seat on the bus, false: does not take the bus')->required(),
        ];
    }
}
