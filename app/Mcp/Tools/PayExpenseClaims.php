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

#[Name('pay_expense_claims')]
#[Description('Records that approved expense claims are paid out from a bank or cash account on a day and mails the people. Releases money: needs approvals:decide in addition to finance:write. No money is moved here. way sepa (a SEPA file) needs the permission finance:sepa (only a human gives it a token) and only on the explicit wish of the human; without it a payout from a bank account is recorded as already transferred (a day up to today). Only record what a human has paid in online banking or handed over in cash.')]
#[IsDestructive]
class PayExpenseClaims extends ApiTool
{
    public const ENDPOINT = ['POST', '/expense-claims/pay'];

    protected string $scope = 'finance:write';

    /** Releasing money needs approvals:decide (Q43), as in the REST API. */
    protected array $alsoNeeds = ['approvals:decide'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'claims' => $schema->array()->items($schema->integer())->description('ids of approved expense claims')->required(),
            'account' => $schema->string()->description('id of a bank or cash account, or "bank" or "cash"')->required(),
            'date' => $schema->string()->description('day of the payout YYYY-MM-DD; for transferred and cash today at the latest (the money was already transferred or handed over)')->required(),
            'way' => $schema->string()->enum(['sepa', 'transferred', 'cash'])->description('sepa (a SEPA file, from a bank account; needs finance:sepa), transferred (already transferred in online banking, from a bank account) or cash (handed over, from a cash account); default from the account: cash from a cash account, from a bank account sepa with finance:sepa, else transferred'),
            'per_person' => $schema->boolean()->description('with a SEPA file: one transfer per person instead of one per claim'),
        ];
    }
}
