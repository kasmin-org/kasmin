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

#[Name('create_event')]
#[Description('Creates an event with the fields of the event form: basic data, bus, roles (capacity, ages, price), sibling discount, cancellation fee, prices by age or date and the payment plan. It starts as a draft unless a status is given. With template (id of an event template) or copy_of (id of an event), title and starts_at, the event is a copy with everything that is configured, all dates moved; change it with update_event. With copy_of, take_over takes the participants along: first with dry_run true – show the human who gets a place, who goes to the waitlist and who is left out and why – and create the event only after their approval. Nobody gets a mail unless send_confirmation is true, only on the explicit wish of the human. Documents and the image are set in the admin interface.')]
class CreateEvent extends ApiTool
{
    public const ENDPOINT = ['POST', '/events'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('title')->required(),
            'starts_at' => $schema->string()->description('start, date and time (ISO 8601; without an offset local time of the installation)')->required(),
            'ends_at' => $schema->string()->description('end, date and time (ISO 8601; without an offset local time of the installation); required unless template or copy_of is given'),
            'template' => $schema->string()->description('id of an event template to copy (list_event_templates); only title and starts_at are used with it'),
            'copy_of' => $schema->string()->description('id of an event to copy; only title, starts_at and the five fields below are used with it'),
            'take_over' => $schema->array()->items($schema->string())->description('with copy_of: roles of the copied event (ids or exact names) whose people come along, if their age fits on the new date; who waited stays on the waitlist with the old date'),
            'take_over_also' => $schema->array()->items($schema->string())->description('with take_over: ids of people in these roles who come along although they are too old or too young'),
            'take_over_not' => $schema->array()->items($schema->string())->description('with take_over: ids of people in these roles who do not come along'),
            'send_confirmation' => $schema->boolean()->description('with take_over: true sends everybody the confirmation of the registration by mail (default false: nobody is told)'),
            'dry_run' => $schema->boolean()->description('with take_over: true only says what would become of everybody; nothing is created'),
            'status' => $schema->string()->description('draft, announced, open, closed, running, finished or archived (cancelled is refused: cancel with cancel_event)'),
            'public_page' => $schema->boolean()->description('the event has a public page'),
            ...EventSchema::basic($schema),
            ...EventSchema::money($schema),
        ];
    }
}
