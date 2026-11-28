<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('rematch_outgoing_payments')]
#[Description('Matches every open outgoing line of the bank statements again – e.g. after a payout was recorded after the import: certain matches (Kasmin\'s own transfer in the reference, IBAN and amount, invoice numbers) are confirmed, the others suggested. Nothing is booked. Answers how many lines were matched.')]
class RematchOutgoingPayments extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/outgoing-payments/match'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'account' => $schema->string()->description('id or exact name of a bank account (default all)'),
        ];
    }
}
