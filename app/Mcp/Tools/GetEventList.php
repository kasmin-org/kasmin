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

#[Name('get_event_list')]
#[Description('One list of an event as a table (headers, rows). "Still missing" in a cell means that nobody has answered yet, never "nothing to report"; notes say how many have not answered and how many were not asked. The attendance list (key attendance, with a column to sign) takes columns, groups, members and blank; its answer names the columns that can be chosen and the parts per group. Confidential lists (health and safety data) need the permission health:read, need the switch "Health and safety data" of the token, and are refused while the organisation does not allow AI processing of all data, and every read of one is recorded in the audit log. Request a confidential list only when the task needs it.')]
#[IsReadOnly]
class GetEventList extends ApiTool
{
    public const ENDPOINT = ['GET', '/events/{event}/lists/{key}'];

    protected string $scope = 'events:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
            'key' => $schema->string()->description('key of the list from list_event_lists, e.g. participants or bus; an own list by its id or exact name')->required(),
            'role' => $schema->string()->description('only this role of the event: its id or exact name'),
            'fields' => $schema->array()->items($schema->string())->description('list of participants only: custom fields (ids or names, see list_person_fields) as further columns; fields the token may not see are refused'),
            'columns' => $schema->array()->items($schema->string())->description('attendance list only: its columns (role, status, birth_date, age, gender, guardians, phone, email, address, field:<id>, question:<form>:<key>); empty = role and the questions marked for it, e.g. a proxy'),
            'groups' => $schema->array()->items($schema->integer())->description('attendance list only: ids of groups of people, one part each (needs people:read)'),
            'members' => $schema->boolean()->description('attendance list only: also the members of these groups who are not registered (needs people:read)'),
            'blank' => $schema->integer()->description('attendance list only: empty rows per part, up to 50'),
        ];
    }
}
