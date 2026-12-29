<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use App\Support\Api\Fields\RecurrenceFields;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('update_recurrence')]
#[Description('Changes the rule of a recurrence from a day on: extend, end earlier or another pattern. Dates from that day on that no longer fit are removed while nobody is registered and no invoice or booking names them, otherwise they stay (kept); new days get a date copied from the last one before. Always dry_run first and show added, removed and kept to the human.')]
#[IsDestructive]
class UpdateRecurrence extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/recurrences/{recurrence}'];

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
        ] + RecurrenceFields::mcp($schema, create: false);
    }
}
