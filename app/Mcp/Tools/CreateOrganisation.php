<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_organisation')]
#[Description('Adds an organisation to the address book: name (unique), is_supplier (it sends supplier invoices) and/or is_customer (it gets invoices) – at least one –, contact_person, address (several lines), email, postal_mail (invoices and reminders by letter), vat_id, iban (checked, stored encrypted; needs the permission approvals:decide in addition – ask the human), bic, customer_number (the number of the organisation at a supplier), note.')]
class CreateOrganisation extends ApiTool
{
    public const ENDPOINT = ['POST', '/organisations'];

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
            'is_supplier' => $schema->boolean()->description('it sends the organisation invoices'),
            'is_customer' => $schema->boolean()->description('it gets invoices and credit notes'),
            'contact_person' => $schema->string()->description('the person to the attention of (on letters and invoices)'),
            'address' => $schema->string()->description('postal address, several lines'),
            'email' => $schema->string()->description('e-mail address; invoices to the organisation go there'),
            'postal_mail' => $schema->boolean()->description('invoices and reminders go by letter (print queue), also with an e-mail address'),
            'vat_id' => $schema->string()->description('VAT number (UID); printed on its invoices'),
            'iban' => $schema->string()->description('IBAN for payments with a SEPA file. Needs approvals:decide'),
            'bic' => $schema->string()->description('BIC'),
            'customer_number' => $schema->string()->description('the number of the organisation at this supplier; it goes into every transfer text'),
            'note' => $schema->string()->description('note'),
        ];
    }
}
