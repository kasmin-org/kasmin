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

#[Name('delete_recurrence')]
#[Description('Makes single events of the dates of a recurrence: they stay as they are but no longer belong together (no changes for several dates, no new dates by the rule). Ask the human first.')]
#[IsDestructive]
class DeleteRecurrence extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/recurrences/{recurrence}'];

    protected string $scope = 'events:write';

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
