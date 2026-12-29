<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_supplier_invoice')]
#[Description('Changes the due date of a supplier invoice (not before its invoice date). Books nothing; amount, account and supplier of an entered invoice do not change (cancel_supplier_invoice for a credit note).')]
class UpdateSupplierInvoice extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/accounting/supplier-invoices/{invoice}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice' => $schema->integer()->description('id of the supplier invoice')->required(),
            'due_on' => $schema->string()->description('the new due date YYYY-MM-DD')->required(),
        ];
    }
}
