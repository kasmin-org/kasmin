<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_group')]
#[Description('Changes a group: name, description, parent group, event or the rules of a dynamic group. Changed rules change the members at once, and automations that react to joining or leaving a group may run for them: ask the human first.')]
class UpdateGroup extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/groups/{group}'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['description', 'event', 'parent', 'filter']), ['group' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('group id')->required(),
            'name' => $schema->string()->description('name'),
            'kind' => $schema->string()->description('manual, dynamic or event'),
            'description' => $schema->string()->description('description'),
            'event' => $schema->string()->description('event id'),
            'parent' => $schema->string()->description('the group it is a subgroup of: id or exact name'),
            'filter' => $schema->object()->description('replaces the filter, as returned by get_group. dynamic: {match: all (AND) or any (OR), rules: [rule or block]}; a block is again {match, not, rules}, at most 3 levels. A rule: {field, not} with age: min, max; events (past events): min, max, value = name of a participant role; membership, role, group: value = id or exact name; newsletter: value = subscribed or only (gets nothing but the newsletter); person_field (custom field): person_field = id or name, op = filled, equals or contains (field_value; of a choice its id or label, only equals) or range (from, to – numbers or dates, also today, today+30). event: {statuses, roles}'),
            'clear' => $schema->array()->items($schema->string())->description('names of fields to empty: description, event, parent, filter'),
        ];
    }
}
