<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_group')]
#[Description('Creates a group: manual, dynamic (members by the rules of filter, in blocks of AND and OR) or event (the participants of an event).')]
class CreateGroup extends ApiTool
{
    public const ENDPOINT = ['POST', '/groups'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/groups';

        return $this->call('POST', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('name')->required(),
            'kind' => $schema->string()->description('manual, dynamic or event')->required(),
            'description' => $schema->string()->description('description'),
            'parent' => $schema->string()->description('the group it is a subgroup of: id or exact name. Mailings to that group also go to this one; roles, fields and forms are not passed on'),
            'event' => $schema->string()->description('event id'),
            'filter' => $schema->object()->description('dynamic: {match: all (AND) or any (OR), rules: [rule or block]}; a block is again {match, not, rules}, at most 3 levels. A rule: {field, not} with age: min, max; events (past events): min, max, value = name of a participant role; membership, role, group: value = id or exact name; newsletter: value = subscribed or only (gets nothing but the newsletter); person_field (custom field): person_field = id or name, op = filled, equals or contains (field_value; of a choice its id or label, only equals) or range (from, to – numbers or dates, also today, today+30). Example: {"match": "all", "rules": [{"field": "age", "min": 18}, {"match": "any", "rules": [{"field": "role", "value": "Team"}, {"field": "group", "value": "Kitchen"}]}]}. event: {statuses, roles}'),
        ];
    }
}
