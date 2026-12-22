<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('change_participations')]
#[Description('Changes the status (registered, confirmed, attended, no_show) and/or the bus seat of several registrations of one event at once, as "Change several" in the admin interface: at most 500, what is not given stays as it is. Every registration is changed on its own; the ones that cannot get it come back under refused with the reason (a registration on the waitlist, offered, cancelled or declined has no status by hand; the bus only for those who have a place). Automations start as for a single change of the status. First with dry_run true: show the human how many change and who does not, and act only after their approval. Cancelling, the waitlist and offers have tools of their own.')]
#[IsDestructive]
class ChangeParticipations extends ApiTool
{
    public const ENDPOINT = ['POST', '/events/{event}/participations/change'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
            'participations' => $schema->array()->items($schema->integer())->description('participation ids from list_participants, at most 500, all of this event')->required(),
            'status' => $schema->string()->description('registered, confirmed, attended or no_show'),
            'bus' => $schema->boolean()->description('true: has a seat on the bus, false: does not take the bus; only for an event with a booked bus'),
            'dry_run' => $schema->boolean()->description('true: only show how many change and who does not'),
        ];
    }
}
