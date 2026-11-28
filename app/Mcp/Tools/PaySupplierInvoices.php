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

#[Name('pay_supplier_invoices')]
#[Description('Records that several supplier invoices are paid with what is still open of each, from a bank or cash account on a day (booked at once). No money is moved and no SEPA file is returned here; only record what a human pays or uploads in online banking.')]
#[IsDestructive]
class PaySupplierInvoices extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/supplier-invoices/pay'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'invoices' => $schema->array()->items($schema->integer())->description('ids of open supplier invoices')->required(),
            'account' => $schema->string()->description('bank or cash account: id, exact name, or "bank" or "cash"')->required(),
            'date' => $schema->string()->description('day of the payment YYYY-MM-DD')->required(),
            'sepa' => $schema->boolean()->description('the payments go into a SEPA file'),
            'per_supplier' => $schema->boolean()->description('one transfer per supplier in the SEPA file'),
        ];
    }
}
