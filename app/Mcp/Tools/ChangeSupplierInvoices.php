<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('change_supplier_invoices')]
#[Description('Gives many open supplier invoices a new due date at once (at most 500), as "Change several" in the list of supplier invoices. Invoices that are paid or cancelled, or whose invoice date is after the new due date, stay as they are and are named per reason. Books nothing. Call it with dry_run true first and show the human the result.')]
class ChangeSupplierInvoices extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/supplier-invoices/change'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'invoices' => $schema->array()->items($schema->integer())->description('ids of the supplier invoices (from list_supplier_invoices), at most 500')->required(),
            'due_on' => $schema->string()->description('the new due date YYYY-MM-DD')->required(),
            'dry_run' => $schema->boolean()->description('true: only what would change, nothing is changed'),
        ];
    }
}
