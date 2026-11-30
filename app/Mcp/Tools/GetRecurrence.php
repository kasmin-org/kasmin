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

#[Name('get_recurrence')]
#[Description('One recurrence of an event: its rule and its dates in order, each with id, title, start, status, its day by the rule, whether it was moved, and the number of registrations. get_event names the recurrence of an event.')]
#[IsReadOnly]
class GetRecurrence extends ApiTool
{
    public const ENDPOINT = ['GET', '/recurrences/{recurrence}'];

    protected string $scope = 'events:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['recurrence' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the recurrence')->required(),
        ];
    }
}
