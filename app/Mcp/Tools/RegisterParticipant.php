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

#[Name('register_participant')]
#[Description('Registers a person for an event in a role. Age limits and capacity apply. The team gives a free place at once, also while others wait or new registrations go to the waitlist (waitlist_first, direct_left of get_event); without a free place the person goes to the waitlist. Sends the registration confirmation to the legal guardians. With quiet true (only for taking over history, e.g. an import, on the word of the human) nobody gets a mail, the event may have any status (also a past one), and status (registered, confirmed, attended, no_show) is set at once without a check of the places.')]
#[IsDestructive]
class RegisterParticipant extends ApiTool
{
    public const ENDPOINT = ['POST', '/events/{event}/registrations'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/events/'.rawurlencode((string) ($args['id'] ?? '')).'/registrations';
        unset($args['id']);

        return $this->call('POST', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
            'person' => $schema->string()->description('person id')->required(),
            'role' => $schema->string()->description('role of the event: its id or exact name')->required(),
            'quiet' => $schema->boolean()->description('true: no mails, also for an event that is closed or past; for taking over history'),
            'status' => $schema->string()->description('only with quiet: registered, confirmed, attended or no_show, set at once'),
            'membership_consent' => $schema->boolean()->description('the person consented to the membership for the duration of the event elsewhere (e.g. on paper); recorded with the text of the type'),
        ];
    }
}
