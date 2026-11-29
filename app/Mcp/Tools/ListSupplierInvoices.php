<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_supplier_invoices')]
#[Description('Supplier invoices, the earliest due first: supplier, number of the supplier, invoice date, due date, amount, paid, cancelled, open, status (open, partially_paid, paid, cancelled), overdue, account, cost centre, text and the payments (IBAN only masked). In pages; meta has total, page and last_page.')]
#[IsReadOnly]
class ListSupplierInvoices extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/supplier-invoices'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->description('open, partially_paid, paid or cancelled'),
            'supplier' => $schema->string()->description('id or exact name of a supplier'),
            'overdue' => $schema->boolean()->description('only open invoices past their due date'),
            'page' => $schema->integer()->description('page number'),
            'per_page' => $schema->integer()->description('entries per page, up to 200 (default 50)'),
        ];
    }
}
