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

#[Name('list_own_lists')]
#[Description('The own lists of the organisation (e.g. Kitchen, Driving licence), which every event has with its own participants: how they are made up – columns, who is on them, confidential and why –, and in "columns" everything that can be chosen as a column, with its key. What a list shows for an event: get_event_list with its id as key.')]
#[IsReadOnly]
class ListOwnLists extends ApiTool
{
    public const ENDPOINT = ['GET', '/own-lists'];

    protected string $scope = 'events:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
