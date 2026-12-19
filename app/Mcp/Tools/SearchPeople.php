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

#[Name('search_people')]
#[Description('Searches people by name, group, age on a day (e.g. the start of an event), number of past events (of one series or all, as participant or in the team) or the value of a custom field (field with field_value, or field_from/field_to for numbers and dates); returns id, names, date of birth, age, and with a filter of events past_events. Use get_person for details.')]
#[IsReadOnly]
class SearchPeople extends ApiTool
{
    public const ENDPOINT = ['GET', '/people'];

    protected string $scope = 'people:read';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/people';

        return $this->call('GET', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('part of the first or last name'),
            'group' => $schema->integer()->description('only members of this group id'),
            'age_from' => $schema->integer()->description('at least this age on age_on'),
            'age_to' => $schema->integer()->description('at most this age on age_on'),
            'age_on' => $schema->string()->description('the day for the age, YYYY-MM-DD (default today), e.g. the first day of an event'),
            'events_min' => $schema->integer()->description('took part in at least this number of past events'),
            'events_max' => $schema->integer()->description('took part in at most this number of past events; 0: never'),
            'events_series' => $schema->integer()->description('count only the events of this series, see list_event_series'),
            'events_kind' => $schema->string()->enum(['participant', 'team'])->description('count only events as a participant or in the team'),
            'newsletter' => $schema->string()->enum(['subscribed', 'not', 'only'])->description('subscribed to the newsletter, not subscribed, or only: subscribed and nothing else (never a member, never registered, no role, no family)'),
            'field' => $schema->string()->description('id or exact name of a custom field, see list_person_fields'),
            'field_value' => $schema->string()->description('with field: equal to this value (text without regard to case; a choice by its id or label: has this one)'),
            'field_from' => $schema->string()->description('with field: number or date (YYYY-MM-DD) at least this'),
            'field_to' => $schema->string()->description('with field: number or date (YYYY-MM-DD) at most this, e.g. passports that expire before a date'),
            'page' => $schema->integer()->description('page number'),
        ];
    }
}
