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

#[Name('reverse_supplier_payment')]
#[Description('Reverses a payment of a supplier invoice that did not happen (e.g. a SEPA file never uploaded, a transfer refused by the bank): its booking is reversed and the amount is open again. Not for a payment the bank statement confirms, nor after the rest of the invoice was cancelled.')]
#[IsDestructive]
class ReverseSupplierPayment extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/supplier-payments/{payment}/reverse'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'payment' => $schema->integer()->description('id of the payment (in the payments of list_supplier_invoices)')->required(),
            'reason' => $schema->string()->description('why the payment did not happen')->required(),
        ];
    }
}
