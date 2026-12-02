<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_membership')]
#[Description('Ends a membership of a person on a day (ends_on = its last day), or lets an ended membership run again (without ends_on); starts_on corrects the first day. It ends nothing else: an overlap with another membership of any type is refused (one membership per person on any day). Nothing is deleted.')]
class UpdateMembership extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/people/{person}/memberships/{membership}'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->argsWithClear($request, ['ends_on']);
        // Only without any change (as before starts_on could be changed) the membership runs again; correcting the first
        // day keeps its last day.
        if (! array_key_exists('starts_on', $args) && ! array_key_exists('ends_on', $args)) {
            $args['ends_on'] = null;
        }

        return $this->callEndpoint($args, ['membership' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
            'id' => $schema->integer()->description('membership id from list_memberships')->required(),
            'ends_on' => $schema->string()->description('last day YYYY-MM-DD; without ends_on and starts_on the membership runs again'),
            'starts_on' => $schema->string()->description('corrected first day YYYY-MM-DD (the last day stays)'),
            'clear' => $schema->array()->items($schema->string())->description('["ends_on"]: the membership runs again (also together with starts_on)'),
        ];
    }
}
