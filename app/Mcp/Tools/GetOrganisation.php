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

#[Name('get_organisation')]
#[Description('One organisation of the address book (id or exact name): supplier and/or customer, contact person, address, e-mail, invoices by post, VAT number, the IBAN only masked, BIC, customer number, note, whether active, what it owes (receivable) and what is owed to it (payable).')]
#[IsReadOnly]
class GetOrganisation extends ApiTool
{
    public const ENDPOINT = ['GET', '/organisations/{organisation}'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'organisation'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'organisation' => $schema->string()->description('id or exact name of the organisation')->required(),
        ];
    }
}
