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
#[Description('Creates an event with the fields of the event form: basic data, bus, roles (capacity, ages, price), sibling discount, cancellation fee, prices by age or date and the payment plan. It starts as a draft unless a status is given. With template (id of an event template) or copy_of (id of an event), title and starts_at, the event is a copy with everything that is configured, all dates moved; change it with update_event. Documents and the image are set in the admin interface.')]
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
            'copy_of' => $schema->string()->description('id of an event to copy; only title and starts_at are used with it'),
            'status' => $schema->string()->description('draft, announced, open, closed, running, finished or archived (cancelled is refused: cancel with cancel_event)'),
            'public_page' => $schema->boolean()->description('the event has a public page'),
            ...EventSchema::basic($schema),
            ...EventSchema::money($schema),
        ];
    }
}
