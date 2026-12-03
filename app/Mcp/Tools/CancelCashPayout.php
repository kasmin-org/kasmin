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

#[Name('cancel_cash_payout')]
#[Description('Cancels a payout of an expense claim in cash that was recorded by mistake (no money handed over): booked the other way round today, the claim is approved (open) again. Only for a payout from a cash account; a bank payout that did not happen is return_expense_payout. With the four-eyes principle on, not by the person the claim is for or who recorded the payout. Needs approvals:decide in addition to finance:write, as paying out. Act only on the decision of a human.')]
#[IsDestructive]
class CancelCashPayout extends ApiTool
{
    public const ENDPOINT = ['POST', '/expense-claims/{claim}/cancel-cash-payout'];

    protected string $scope = 'finance:write';

    /** As paying out (Q43, BK8), as in the REST API. */
    protected array $alsoNeeds = ['approvals:decide'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['claim' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('expense claim id from list_expense_claims (status paid, in cash)')->required(),
            'reason' => $schema->string()->description('why, for the audit log (optional)'),
        ];
    }
}
