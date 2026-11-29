<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_event_series')]
#[Description('Creates an event series.')]
class CreateEventSeries extends ApiTool
{
    public const ENDPOINT = ['POST', '/event-series'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('name')->required(),
            'cost_center' => $schema->string()->description('cost centre its events book on (there is none per event): id or exact name of an existing one; leave out for a new one with the name of the series'),
        ];
    }
}
