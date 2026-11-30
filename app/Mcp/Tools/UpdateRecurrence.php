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
            'from' => $schema->string()->description('the day from which the new rule counts (YYYY-MM-DD)')->required(),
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
