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

#[Name('cancel_expense_claim_approval')]
#[Description('Takes back the approval of an expense claim that is not paid out yet (e.g. approved by mistake or on the wrong account): the expense is booked the other way round today and the claim is submitted again, to be approved anew or rejected. With the four-eyes principle on, not by the one who entered it or whose it is. Not for the rest of an advance. Needs approvals:decide in addition to finance:write, as approving. Act only on the decision of a human.')]
#[IsDestructive]
class CancelExpenseClaimApproval extends ApiTool
{
    public const ENDPOINT = ['POST', '/expense-claims/{claim}/cancel-approval'];

    protected string $scope = 'finance:write';

    /** As approving (Q43, BH4), as in the REST API. */
    protected array $alsoNeeds = ['approvals:decide'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['claim' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('expense claim id from list_expense_claims (status approved)')->required(),
            'reason' => $schema->string()->description('why, for the audit log (optional)'),
        ];
    }
}
