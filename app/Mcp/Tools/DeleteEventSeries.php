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

#[Name('delete_event_series')]
#[Description('Deletes an event series (0.42): its events go to no series or into the series into, their booking lines in open periods are moved onto the cost centre they book on then; closed periods stay. Cannot be undone: show the human preview_event_series_deletion first and ask.')]
#[IsDestructive]
class DeleteEventSeries extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/event-series/{series}'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'series' => $schema->integer()->description('id of the series')->required(),
            'into' => $schema->integer()->description('id of another series its events go into (default: none – they book on the standard cost centre)'),
        ];
    }
}
