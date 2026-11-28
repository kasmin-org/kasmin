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

#[Name('book_outgoing_payment')]
#[Description('Books an outgoing line of the bank statement that has no booking in Kasmin, on its day and from its bank account, and matches it: kind account (a booking on an account, e.g. bank fees), supplier_invoice (the payment of an open supplier invoice, e.g. a direct debit), expense_claims (approved claims transferred in online banking, together the amount; the people get the payout mail) or refund (a proposed refund paid back). Bookings cannot be changed: show the human what will be booked first.')]
#[IsDestructive]
class BookOutgoingPayment extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/outgoing-payments/{line}/book'];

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
            'kind' => $schema->string()->description('account, supplier_invoice, expense_claims or refund')->required(),
            'account' => $schema->string()->description('kind account: id, exact name or number of the account (not the bank account, not one kept per person or supplier)'),
            'cost_center' => $schema->string()->description('kind account, for income and expenses: id or exact name of the cost centre (default the standard one)'),
            'text' => $schema->string()->description('kind account: text of the booking (default payee and reference of the line)'),
            'supplier_invoice' => $schema->integer()->description('kind supplier_invoice: id of the open supplier invoice'),
            'expense_claims' => $schema->array()->items($schema->integer())->description('kind expense_claims: ids of approved expense claims'),
            'refund' => $schema->integer()->description('kind refund: id of the proposed refund (list_refunds)'),
        ];
    }
}
