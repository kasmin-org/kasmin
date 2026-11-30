<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_organisation')]
#[Description('Changes an organisation of the address book (id or exact name): only the fields sent change; active false switches it off (it then no longer appears for new invoices). An organisation stays a supplier while it has supplier invoices and a customer while it has invoices. Fields named in clear are emptied, e.g. clear ["iban"] removes the saved IBAN. A new or other IBAN needs the permission approvals:decide in addition: never change it on your own, show the human the IBAN and ask first.')]
class UpdateOrganisation extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/organisations/{organisation}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->argsWithClear($request, ['address', 'email', 'iban', 'bic', 'customer_number', 'note', 'vat_id', 'contact_person']), 'organisation'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'organisation' => $schema->string()->description('id or exact name of the organisation')->required(),
            'name' => $schema->string()->description('new unique name'),
            'is_supplier' => $schema->boolean()->description('it sends the organisation invoices'),
            'is_customer' => $schema->boolean()->description('it gets invoices and credit notes'),
            'contact_person' => $schema->string()->description('the person to the attention of'),
            'address' => $schema->string()->description('postal address'),
            'email' => $schema->string()->description('e-mail address'),
            'postal_mail' => $schema->boolean()->description('invoices and reminders go by letter'),
            'vat_id' => $schema->string()->description('VAT number (UID)'),
            'iban' => $schema->string()->description('new IBAN. Needs approvals:decide'),
            'bic' => $schema->string()->description('BIC'),
            'customer_number' => $schema->string()->description('customer number of the organisation at the supplier'),
            'note' => $schema->string()->description('note'),
            'active' => $schema->boolean()->description('false switches the organisation off'),
            'clear' => $schema->array()->items($schema->string())->description('optional fields to empty: address, email, iban, bic, customer_number, note, vat_id, contact_person'),
        ];
    }
}
