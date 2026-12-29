<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use App\Mcp\EventSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_event')]
#[Description('Changes an event with the fields of the event form (basic data, bus, roles, discounts, prices, payment plan); only the fields that are sent change. With roles, the listed roles are created or changed and roles that are not listed are removed (a role with registrations cannot be removed) – send all roles of get_event that should stay. prices replaces all prices by age or date; installments works like roles: an instalment is found by its id (or by its exact label), the others are removed. Changed prices and instalments change draft invoices and future invoices. Changing status, dates or the registration window has effect on the registration of families: ask the human first.')]
class UpdateEvent extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/events/{event}'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        unset($args['clear']);
        // Empty values are left out of the arguments, so fields are emptied by name; a field that is required is refused by the API.
        foreach ((array) ($request->get('clear') ?? []) as $field) {
            if (is_string($field) && ! array_key_exists($field, $args) && ! in_array($field, ['id', 'clear', 'roles'], true)) {
                $args[$field] = null;
            }
        }

        return $this->callEndpoint($args, ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
            'title' => $schema->string()->description('title'),
            'starts_at' => $schema->string()->description('start, date and time (ISO 8601; without an offset local time of the installation)'),
            'ends_at' => $schema->string()->description('end, date and time (ISO 8601; without an offset local time of the installation)'),
            'status' => $schema->string()->description('draft, announced, open, closed, running, finished or archived; cancelled only stays on a cancelled event – cancel with cancel_event'),
            'public_page' => $schema->boolean()->description('the event has a public page'),
            ...EventSchema::basic($schema),
            ...EventSchema::money($schema),
            'clear' => $schema->array()->items($schema->string())->description('names of optional fields to empty, e.g. ["location", "registration_closes_at"]'),
        ];
    }
}
