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

#[Name('update_participation_status')]
#[Description('Changes the status of a participation. The status cancelled frees the place for the waitlist (which can send offers to others), sends the cancellation confirmation to the legal guardians and recalculates draft invoices; a reason can be stored. A participation that is cancelled, declined, attended or a no-show cannot be cancelled. Otherwise only registered, confirmed, attended or no_show, and only from one of them (the waitlist and offers have tools of their own); set without mails, automations start as for every change of the status. With membership_consent true it records a consent to the membership for the duration given elsewhere. On the waitlist, priority true (with priority_reason) puts the person first, and skip_reason leaves it out of the offers. Ask the human first.')]
#[IsDestructive]
class UpdateParticipationStatus extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/participations/{participation}'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['skip_reason']), ['participation' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('participation id from list_participants')->required(),
            'status' => $schema->string()->description('registered, confirmed, attended, no_show or cancelled (not needed with membership_consent, priority or skip_reason)'),
            'reason' => $schema->string()->description('reason, only with the status cancelled'),
            'priority' => $schema->boolean()->description('only on the waitlist: true puts the person first, false takes that back'),
            'priority_reason' => $schema->string()->description('why the person has priority; needed with priority true, shown in the admin interface only'),
            'skip_reason' => $schema->string()->description('only on the waitlist: leaves the person out of the offers, with this reason; for the team and the copy of the data of the person, no health data'),
            'clear' => $schema->array()->items($schema->string()->enum(['skip_reason']))->description('skip_reason: the person gets offers again'),
            'membership_consent' => $schema->boolean()->description('true: records the consent to the membership for the duration of the event, given elsewhere (e.g. on paper), where the list says "Consent missing"; only on the word of the human'),
        ];
    }
}
