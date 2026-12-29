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
#[Description('Ends a membership of a person on a day (ends_on = its last day), or lets an ended membership run again (without ends_on); starts_on corrects the first day, type the type entered wrongly (a change of the type from a day on is add_membership), fee_paid_until the last year whose fee was paid in the system used before. It ends nothing else: an overlap with another membership of any type is refused (one membership per person on any day). Nothing is deleted. A membership for the duration of an event follows its registration and is refused here.')]
class UpdateMembership extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/people/{person}/memberships/{membership}'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->argsWithClear($request, ['ends_on', 'fee_paid_until']);
        // Only without any change (as before starts_on and type could be changed) the membership runs again; correcting the
        // first day, the type or "fee paid until" keeps its last day.
        if (! array_key_exists('starts_on', $args) && ! array_key_exists('ends_on', $args) && ! array_key_exists('type', $args) && ! array_key_exists('fee_paid_until', $args)) {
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
            'ends_on' => $schema->string()->description('last day YYYY-MM-DD; without ends_on, starts_on and type the membership runs again'),
            'starts_on' => $schema->string()->description('corrected first day YYYY-MM-DD (the last day stays)'),
            'type' => $schema->string()->description('corrected membership type: id or exact name, see list_membership_types'),
            'fee_paid_until' => $schema->integer()->description('the last year whose fee was paid in the system used before (1900 to next year): the fee runs leave this year and every earlier one out, also instalments of a joining fee of those years'),
            'clear' => $schema->array()->items($schema->string())->description('["ends_on"]: the membership runs again (also together with starts_on); ["fee_paid_until"]: no year paid before any more'),
        ];
    }
}
