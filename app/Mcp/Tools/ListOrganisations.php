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

#[Name('list_organisations')]
#[Description('The address book of organisations (firms, organisers, municipalities) by name: whether each is a supplier (sends supplier invoices) and/or a customer (gets invoices), contact person, address, e-mail, whether invoices go by post, VAT number, the IBAN only masked, BIC, customer number, note, whether active, what it still owes (receivable) and what is still owed to it (payable), and its number of invoices.')]
#[IsReadOnly]
class ListOrganisations extends ApiTool
{
    public const ENDPOINT = ['GET', '/organisations'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['supplier', 'customer'])->description('only suppliers or only customers'),
            'active' => $schema->boolean()->description('only active (true) or switched off (false) organisations'),
            'search' => $schema->string()->description('part of the name, contact person, e-mail or VAT number'),
        ];
    }
}
