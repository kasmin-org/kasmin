<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_supplier')]
#[Description('Creates a supplier (a firm or person outside the organisation that sends invoices): name (unique), address, email, iban (checked, stored encrypted; needs the permission approvals:decide in addition – ask the human), bic, customer_number (the number of the organisation at the supplier), note.')]
class CreateSupplier extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/suppliers'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('unique name')->required(),
            'address' => $schema->string()->description('postal address, several lines'),
            'email' => $schema->string()->description('e-mail address'),
            'iban' => $schema->string()->description('IBAN for payments with a SEPA file. Needs approvals:decide'),
            'bic' => $schema->string()->description('BIC'),
            'customer_number' => $schema->string()->description('the number of the organisation at this supplier; it goes into every transfer text'),
            'note' => $schema->string()->description('note'),
        ];
    }
}
