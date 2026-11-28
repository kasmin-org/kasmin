<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('match_outgoing_payment')]
#[Description('Matches an outgoing line of the bank statement with the bookings that paid it: without bookings its suggestion is confirmed; with bookings (ids from list_outgoing_payment_candidates) they must together take exactly the amount of the line out of its bank account. Nothing is booked; reset_outgoing_payment undoes it.')]
class MatchOutgoingPayment extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/outgoing-payments/{line}/match'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'line' => $schema->integer()->description('id of the line')->required(),
            'bookings' => $schema->array()->items($schema->integer())->description('ids of the bookings (not their numbers); leave out to confirm the suggestion'),
        ];
    }
}
