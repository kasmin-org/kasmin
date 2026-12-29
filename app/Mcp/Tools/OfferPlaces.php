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

#[Name('offer_places')]
#[Description('Offers one or several people a place of an event, until the end of a day, with a reason that is recorded (never in the mail). Each person gets an offer and a mail of its own (for a child its legal guardian) and accepts or declines in the portal. Answers for every person: offered, or skipped with the reason (already registered, an open offer, declined before, age, no place left). First with dry_run true: show the human who would get an offer, who is left out and how many places are free, and act only after their approval. more_than_free true only on the explicit wish of the human. search_people finds people by age and past events.')]
#[IsDestructive]
class OfferPlaces extends ApiTool
{
    public const ENDPOINT = ['POST', '/events/{event}/offers'];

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
            'people' => $schema->array()->items($schema->string())->description('person ids, at most 200')->required(),
            'role' => $schema->string()->description('role of the event: its id or exact name')->required(),
            'until' => $schema->string()->description('last day of the offer YYYY-MM-DD')->required(),
            'reason' => $schema->string()->description('why these people get a place now; for the team and the copy of the data of the person, no health data')->required(),
            'dry_run' => $schema->boolean()->description('true: only show what would happen'),
            'more_than_free' => $schema->boolean()->description('true: also more offers than free places, after the human has agreed'),
        ];
    }
}
