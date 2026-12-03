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
#[Description('Books an outgoing line of the bank statement that has no booking in Kasmin, on its day and from its bank account, and matches it: kind account (a booking on an account, e.g. bank fees), supplier_invoice (the payment of an open supplier invoice, e.g. a direct debit), expense_claims (approved claims transferred in online banking, together the amount; the people get the payout mail) refund (a proposed refund paid back) or overpaid (more money went to a person than Kasmin booked, e.g. 80.00 transferred for a claim of 50.00: the bookings that are part of the line and the difference as an advance to the person, who gives it back or settles it with the next receipts). supplier_invoice, expense_claims, refund and overpaid mark money as paid out: they need approvals:decide in addition to finance:write. Bookings cannot be changed: show the human what will be booked first.')]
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
            'kind' => $schema->string()->description('account, supplier_invoice, expense_claims, refund or overpaid')->required(),
            'account' => $schema->string()->description('kind account: id, exact name or number of the account (not the bank account, not one kept per person or supplier)'),
            'cost_center' => $schema->string()->description('kind account, for income and expenses: id or exact name of the cost centre (default the standard one)'),
            'supplier_invoice' => $schema->integer()->description('kind supplier_invoice: id of the open supplier invoice'),
            'expense_claims' => $schema->array()->items($schema->integer())->description('kind expense_claims: ids of approved expense claims'),
            'refund' => $schema->integer()->description('kind refund: id of the proposed refund (list_refunds)'),
            'person' => $schema->string()->description('kind overpaid: public id of the person who got the money (gets the difference as an advance)'),
            'bookings' => $schema->array()->items($schema->integer())->description('kind overpaid: ids of the bookings that are part of the line, e.g. the payout (list_outgoing_payment_candidates); may be empty'),
            'text' => $schema->string()->description('kind account: text of the booking (default payee and reference of the line); kind overpaid: what it was, for the purpose of the advance'),
        ];
    }
}
