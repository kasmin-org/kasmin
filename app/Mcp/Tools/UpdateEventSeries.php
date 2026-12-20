<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_event_series')]
#[Description('Changes the name or the cost centre of an event series. Another cost centre counts from now on: what the events of the series have booked so far stays on the cost centre it was booked on.')]
class UpdateEventSeries extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/event-series/{series}'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['series' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('series id')->required(),
            'name' => $schema->string()->description('name'),
            'cost_center' => $schema->string()->description('cost centre its events book on (there is none per event): id or exact name'),
        ];
    }
}
