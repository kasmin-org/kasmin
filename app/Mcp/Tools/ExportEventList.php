<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('export_event_list')]
#[Description('One list of an event as a file: format pdf, xlsx or csv, with the same choices as get_event_list (role, fields; the attendance list as PDF with its column to sign: columns, groups, members, blank). A text with file_name, content_type, size and uri, then the file as an embedded resource: a CSV as text, PDF and XLSX as base64 (at most 8 MB, larger files via REST). Confidential lists (health and safety data) need the permission health:read and the switch "Health and safety data" of the token, and are refused while the organisation does not allow AI processing of all data; every export is recorded in the audit log. The rows themselves are in get_event_list: request the file only when the human wants the file.')]
#[IsReadOnly]
class ExportEventList extends ApiTool
{
    public const ENDPOINT = ['GET', '/events/{event}/lists/{key}/export'];

    protected string $scope = 'events:read';

    /** Package 05: the file over MCP with the rights of REST. */
    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
            'key' => $schema->string()->description('key of the list from list_event_lists, e.g. participants or bus; an own list by its id or exact name')->required(),
            'format' => $schema->string()->enum(['pdf', 'xlsx', 'csv'])->description('pdf, xlsx or csv (csv comes as text)')->required(),
            'role' => $schema->string()->description('only this role of the event: its id or exact name'),
            'fields' => $schema->array()->items($schema->string())->description('list of participants only: custom fields (ids or names, see list_person_fields) as further columns; fields the token may not see are refused'),
            'columns' => $schema->array()->items($schema->string())->description('attendance list only: its columns (role, status, birth_date, age, gender, guardians, phone, email, address, field:<id>, question:<form>:<key>); empty = role and the questions marked for it'),
            'groups' => $schema->array()->items($schema->integer())->description('attendance list only: ids of groups of people, one part each (needs people:read)'),
            'members' => $schema->boolean()->description('attendance list only: also the members of these groups who are not registered (needs people:read)'),
            'blank' => $schema->integer()->description('attendance list only: empty rows per part for people who come unannounced, up to 50'),
        ];
    }
}
