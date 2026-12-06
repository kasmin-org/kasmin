<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('reinstate_event')]
#[Description('A cancelled event takes place after all (88B, the action "Take place after all"): it gets the status given (any but cancelled, default announced), its deposits are no longer held and the reminders of its open invoices go on. Registrations and invoices cancelled with the event stay cancelled and nobody gets a mail – suggest a mailing to the human. Recorded in the audit log. The status of a cancelled event cannot be changed with update_event. Only on the decision of a human.')]
class ReinstateEvent extends ApiTool
{
    public const ENDPOINT = ['POST', '/events/{event}/reinstate'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('public id of the event')->required(),
            'status' => $schema->string()->description('status the event gets: draft, announced, open, closed, running, finished or archived (default announced)'),
        ];
    }
}
