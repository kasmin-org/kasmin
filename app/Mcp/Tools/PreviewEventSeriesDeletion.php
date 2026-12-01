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

#[Name('preview_event_series_deletion')]
#[Description('What deleting an event series would do (0.42): its events go to no series (standard cost centre) or into the series into, and their booking lines in open periods move from its cost centre onto that one – the number of events and lines and their sums. Changes nothing.')]
#[IsReadOnly]
class PreviewEventSeriesDeletion extends ApiTool
{
    public const ENDPOINT = ['GET', '/event-series/{series}/deletion'];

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
