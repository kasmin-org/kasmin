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
#[Description('Changes the status of a participation. The status cancelled frees the place for the waitlist (which can send offers to others), sends the cancellation confirmation to the legal guardians and recalculates draft invoices; a reason can be stored. A participation that is cancelled, declined, attended or a no-show cannot be cancelled. Other statuses are set as they are, without mails and without the checks of a registration. With membership_consent true it records a consent to the membership for the duration given elsewhere. Ask the human first.')]
#[IsDestructive]
class UpdateParticipationStatus extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/participations/{participation}'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['participation' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('participation id from list_participants')->required(),
            'status' => $schema->string()->description('requested, registered, confirmed, waitlist, offered, cancelled, declined, attended or no_show (not needed with membership_consent)'),
            'reason' => $schema->string()->description('reason, only with the status cancelled'),
            'membership_consent' => $schema->boolean()->description('true: records the consent to the membership for the duration of the event, given elsewhere (e.g. on paper), where the list says "Consent missing"; only on the word of the human'),
        ];
    }
}
