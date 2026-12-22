<?php

namespace App\Support\Api\Fields;

/** The fields of a recurrence: the rule, shared by creating a recurrence and by a new rule from a day on. */
final class RecurrenceFields extends ApiFieldSet
{
    public static function fields(): array
    {
        return [
            'event' => ['type' => 'string', 'description' => 'id of the event to repeat (the first date)', 'create' => true, 'only' => 'create'],
            'from' => ['type' => 'string', 'description' => 'the day from which the new rule counts (YYYY-MM-DD)', 'update' => true, 'only' => 'update'],
            'frequency' => ['type' => 'string', 'description' => 'daily, weekly or monthly; left out when changing: as so far', 'enum' => ['daily', 'weekly', 'monthly'], 'create' => true],
            'interval' => ['type' => 'integer', 'description' => 'every n days, weeks or months, 1 to 99 (default 1)'],
            'weekdays' => ['type' => 'integers', 'description' => 'weekly: ISO weekdays 1 (Monday) to 7 (Sunday); default the weekday of the event'],
            'monthly_by' => ['type' => 'string', 'description' => 'monthly: weekday (e.g. the first Tuesday, default) or day (e.g. the 15th)', 'enum' => ['day', 'weekday']],
            'month_day' => ['type' => 'integer', 'description' => 'monthly by day: 1 to 31 (months without that day are left out)'],
            'week_of_month' => ['type' => 'integer', 'description' => 'monthly by weekday: 1 to 4, or -1 for the last'],
            'weekday' => ['type' => 'integer', 'description' => 'monthly by weekday: ISO weekday 1 to 7'],
            'until' => ['type' => 'string', 'description' => 'last day (YYYY-MM-DD); or count'],
            'count' => ['type' => 'integer', 'description' => 'number of dates (with the first one); or until'],
            'dry_run' => ['type' => 'boolean', 'description' => 'true: only show what would happen, change nothing'],
        ];
    }
}
