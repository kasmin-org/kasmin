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

#[Name('update_participation')]
#[Description('Changes one participation: its status, the bus, the waitlist priority, the consent to a membership or the price of the place; any of them in one call. Status: only registered, confirmed, attended or no_show, and only from one of them (the waitlist and offers have tools of their own); no mails, automations start as for every change of the status. cancelled frees the place for the waitlist (which can send offers to others), sends the cancellation confirmation to the legal guardians and recalculates draft invoices; a reason can be stored; a participation that is cancelled, declined, attended or a no-show cannot be cancelled. bus: whether the person has a seat on the bus of an event with a booked bus (bus_seats), for both journeys together; everybody who takes part has one until it is set to false. price (needs finance:write) sets the price of this place by hand, with price_reason, e.g. for a family that cannot pay the full price; 0 is a free place; clear ["price"] brings the normal price back; draft invoices are calculated anew, invoices already issued stay as they are. On the waitlist, priority true (with priority_reason) puts the person first. membership_consent true records a consent to the membership for the duration given elsewhere. Ask the human first.')]
#[IsDestructive]
class UpdateParticipation extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/participations/{participation}'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['price']), ['participation' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('participation id from list_participants')->required(),
            'status' => $schema->string()->description('registered, confirmed, attended, no_show or cancelled'),
            'reason' => $schema->string()->description('reason, only with the status cancelled'),
            'bus' => $schema->boolean()->description('true: has a seat on the bus, false: does not take the bus; only for an event with a booked bus'),
            'priority' => $schema->boolean()->description('only on the waitlist: true puts the person first, false takes that back'),
            'priority_reason' => $schema->string()->description('why the person has priority; needed with priority true, shown in the admin interface only'),
            'membership_consent' => $schema->boolean()->description('true: records the consent to the membership for the duration of the event, given elsewhere (e.g. on paper), where the list says "Consent missing"; only on the word of the human'),
            'price' => $schema->number()->description('the price of this place in euros; needs the scope finance:write'),
            'price_reason' => $schema->string()->description('the reason; needed with price, shown in the admin interface only'),
            'clear' => $schema->array()->items($schema->string()->enum(['price']))->description('price: the normal price counts again'),
        ];
    }
}
