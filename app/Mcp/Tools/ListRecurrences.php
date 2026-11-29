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

#[Name('list_recurrences')]
#[Description('Lists the recurring dates (recurrences) with their rule, newest first. The dates of one are in get_recurrence.')]
#[IsReadOnly]
class ListRecurrences extends ApiTool
{
    public const ENDPOINT = ['GET', '/recurrences'];

    protected string $scope = 'events:read';

    public function handle(Request $request): Response
    {
        return $this->call('GET', '/recurrences');
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
