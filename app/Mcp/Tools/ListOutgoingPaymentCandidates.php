<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_outgoing_payment_candidates')]
#[Description('The bookings an outgoing line of the bank statement can be matched with: they take money out of its bank account (not more than the line, which they make up together), are not confirmed by another line and are dated from a year before to a month after the line, the nearest first; each with the amount it takes out. suggestion has the ids Kasmin suggests.')]
#[IsReadOnly]
class ListOutgoingPaymentCandidates extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/outgoing-payments/{line}/candidates'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'line' => $schema->integer()->description('id of the line (list_outgoing_payments)')->required(),
        ];
    }
}
