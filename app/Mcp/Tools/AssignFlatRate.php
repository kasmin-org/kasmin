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

#[Name('assign_flat_rate')]
#[Description('Assigns a flat rate of an event to a person with a quantity (e.g. 230 km); a person gets each rate once. This makes an expense claim of rate x quantity, paid out or donated like every other; it is approved at once when the token has approvals:decide and its owner may approve it (not with the four-eyes principle on), otherwise it waits for an approval, and then booked. Show the human person, rate and quantity and ask first.')]
#[IsDestructive]
class AssignFlatRate extends ApiTool
{
    public const ENDPOINT = ['POST', '/flat-rates/{rate}/assign'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['rate' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('flat rate id from list_event_flat_rates')->required(),
            'person' => $schema->string()->description('public id of the person')->required(),
            'quantity' => $schema->number()->description('quantity in the unit of the rate, e.g. kilometres or nights (not for a fixed amount without a unit; default 1)'),
            'note' => $schema->string()->description('optional note added to the purpose, e.g. the route'),
            'date' => $schema->string()->description('day of the claim YYYY-MM-DD, not in the future (default: the last day of the event, at most today)'),
        ];
    }
}
