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

#[Name('create_supplier_invoice')]
#[Description('Enters an invoice of a supplier and books it at once on the invoice date (expense against the payables of the supplier); the same number of the same supplier is refused twice. No file. Bookings cannot be changed: show the human supplier, number, amount, account and cost centre first.')]
#[IsDestructive]
class CreateSupplierInvoice extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/supplier-invoices'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'supplier' => $schema->string()->description('id or exact name of the supplier')->required(),
            'number' => $schema->string()->description('the number the supplier gave the invoice')->required(),
            'issued_on' => $schema->string()->description('invoice date YYYY-MM-DD, not in the future')->required(),
            'due_on' => $schema->string()->description('due date YYYY-MM-DD (empty: at once)'),
            'amount' => $schema->number()->description('total in euro')->required(),
            'account' => $schema->string()->description('expense account: id, exact name or account number (default other expenses)'),
            'cost_center' => $schema->string()->description('cost centre: id or exact name'),
            'event' => $schema->string()->description('public id of the event the invoice is for (optional): the expense books on the cost centre of its series, and on prepaid expenses while the event lies in a later period'),
            'text' => $schema->string()->description('what the invoice is for')->required(),
            'asset' => $schema->object()->description('only for an invoice on an asset account: the fixed asset it buys, with useful_life_years (years, required then), name and depreciation_account'),
        ];
    }
}
