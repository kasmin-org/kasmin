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

#[Name('cancel_supplier_invoice')]
#[Description('Cancels what is still open of a supplier invoice – for a credit note or a cash discount of the supplier – and books it back from the expense. Final: it cannot be undone and the payments of the invoice can no longer be reversed. Show the human the open amount first.')]
#[IsDestructive]
class CancelSupplierInvoice extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/supplier-invoices/{invoice}/cancel'];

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
            'date' => $schema->string()->description('day of the booking YYYY-MM-DD (default today)'),
            'reason' => $schema->string()->description('reason, e.g. credit note no. 15 or 2 % cash discount')->required(),
        ];
    }
}
