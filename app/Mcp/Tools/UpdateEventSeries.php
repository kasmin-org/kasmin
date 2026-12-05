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
#[Description('Changes the name or the cost centre of an event series. A series that gets another cost centre (also one without a cost centre so far) moves the booking lines of its events in open periods from the cost centre it booked on (its own, or the standard one) onto the new one: without confirm true the answer is HTTP 422 with the preview (moved: lines, income, expense, deferred) and nothing changes – show it to the human and ask first.')]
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
            'confirm' => $schema->boolean()->description('true to move the booking lines shown in the preview (only after the human agreed)'),
        ];
    }
}
