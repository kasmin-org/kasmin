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

#[Name('create_recurrence')]
#[Description('Repeats an event by a rule (e.g. every first Tuesday of the month, every week on Monday and Thursday, until a day or for a number of dates): every further date is a copy of the event with roles, prices, payment plan, questions and documents, at the same time of day, and an event of its own (moved or cancelled alone with update_event). Try it with dry_run and show the dates to the human first.')]
class CreateRecurrence extends ApiTool
{
    public const ENDPOINT = ['POST', '/recurrences'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->call('POST', '/recurrences', $this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return RecurrenceFields::mcp($schema, create: true);
    }
}
