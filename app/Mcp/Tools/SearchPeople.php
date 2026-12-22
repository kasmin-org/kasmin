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
#[Description('Searches people by name, group, membership (running, future, ended or none on a day or in a period, of a type), years of membership, children and legal guardians, how they are reached, age on a day (e.g. the start of an event), number of past events (of one series or all, as participant or in the team), the value of a custom field (field with field_value, or field_from/field_to for numbers and dates) or the source_id of an import; returns id, names, date of birth, age, membership (status, joined_on, left_on), and with a filter of events past_events. In pages. Use get_person for details.')]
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
            'membership' => $schema->string()->enum(['running', 'future', 'ended', 'none'])->description('membership on member_on (default today), or at any time from member_on to member_until'),
            'membership_type' => $schema->string()->description('id or exact name of a membership type, see list_membership_types (alone: running memberships of the type)'),
            'membership_kind' => $schema->string()->enum(['lasting', 'event'])->description('only lasting memberships, or only those for the duration of an event'),
            'member_on' => $schema->string()->description('day of the membership filter, YYYY-MM-DD; with member_until the first day of a period'),
            'member_until' => $schema->string()->description('last day of the period of the membership filter, e.g. YYYY-12-31 for a whole year'),
            'member_years_min' => $schema->integer()->description('lasting member today for at least so many years (jubilees)'),
            'children' => $schema->boolean()->description('true: only people with a legal guardian; false: only without'),
            'guardians' => $schema->boolean()->description('true: only people who are the legal guardian of a child; false: only others'),
            'reach' => $schema->string()->enum(['post', 'email', 'unreachable'])->description('how the person is reached: letters by post, e-mail, or not at all'),
            'overlaps' => $schema->boolean()->description('true: only people with memberships that overlap (to correct)'),
            'source' => $schema->string()->description('with source_id: the source of an import'),
            'source_id' => $schema->array()->items($schema->string())->description('ids of rows of the source (up to 200): the people the import made of them'),
            'page' => $schema->integer()->description('page number'),
            'per_page' => $schema->integer()->description('people per page, default 50, at most 200'),
        ];
    }
}
