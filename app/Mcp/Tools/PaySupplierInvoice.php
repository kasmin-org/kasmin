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

#[Name('pay_supplier_invoice')]
#[Description('Records that one supplier invoice is paid – in full or a part – from a bank or cash account on a day (booked at once). Releases money: needs approvals:decide in addition to finance:write. No money is moved here, and a SEPA file (sepa) needs the permission finance:sepa that only a human gives a token; only record what a human has paid in online banking or what the bank took by direct debit.')]
#[IsDestructive]
class PaySupplierInvoice extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/supplier-invoices/{invoice}/payments'];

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
            'invoice' => $schema->integer()->description('id of the supplier invoice')->required(),
            'amount' => $schema->number()->description('amount in euro (default what is still open)'),
            'account' => $schema->string()->description('bank or cash account: id, exact name, or "bank" or "cash"')->required(),
            'date' => $schema->string()->description('day of the payment YYYY-MM-DD')->required(),
            'sepa' => $schema->boolean()->description('from a bank account: the answer has the SEPA file in sepa_xml for a human to upload; needs the permission finance:sepa (default false: only record what was paid)'),
        ];
    }
}
