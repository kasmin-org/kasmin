<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_recurrence')]
#[Description('Repeats an event by a rule (e.g. every first Tuesday of the month, every week on Monday and Thursday, until a day or for a number of dates): every further date is a copy of the event with roles, prices, payment plan, questions, rounds, documents and flat rates, at the same time of day, and an event of its own (moved or cancelled alone with update_event). Try it with dry_run and show the dates to the human first.')]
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
        return [
            'event' => $schema->string()->description('id of the event to repeat (the first date)')->required(),
            'frequency' => $schema->string()->description('daily, weekly or monthly')->required(),
            'interval' => $schema->integer()->description('every n days, weeks or months, 1 to 99 (default 1)'),
            'weekdays' => $schema->array()->items($schema->integer())->description('weekly: ISO weekdays 1 (Monday) to 7 (Sunday); default the weekday of the event'),
            'monthly_by' => $schema->string()->description('monthly: weekday (e.g. the first Tuesday, default) or day (e.g. the 15th)'),
            'month_day' => $schema->integer()->description('monthly by day: 1 to 31 (months without that day are left out)'),
            'week_of_month' => $schema->integer()->description('monthly by weekday: 1 to 4, or -1 for the last'),
            'weekday' => $schema->integer()->description('monthly by weekday: ISO weekday 1 to 7'),
            'until' => $schema->string()->description('last day (YYYY-MM-DD); or count'),
            'count' => $schema->integer()->description('number of dates (with the first one); or until'),
            'dry_run' => $schema->boolean()->description('true: only show what would happen'),
        ];
    }
}
