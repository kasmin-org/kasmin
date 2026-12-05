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

#[Name('return_expense_payout')]
#[Description('Books back the payout of a paid expense claim that the bank did not carry out or sent back (e.g. wrong IBAN): the claim is approved again and can be paid out anew. If the bank statement shows the payout, give the incoming payment with which the money came back (list_payments, not assigned, same amount); it is taken off Unclear payments. One transfer for several claims (e.g. one per person) comes back as a whole: all claims of the line are booked back together, the payment is their sum (the answer lists them in returned; a refusal names them in claims). Show the human the claim and the reason first and act only after their approval.')]
#[IsDestructive]
class ReturnExpensePayout extends ApiTool
{
    public const ENDPOINT = ['POST', '/expense-claims/{claim}/return'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['claim' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the paid expense claim (list_expense_claims)')->required(),
            'reason' => $schema->string()->description('why it came back, e.g. "IBAN wrong"')->required(),
            'payment' => $schema->integer()->description('id of the incoming payment with which the money came back – needed when the statement shows the payout'),
        ];
    }
}
