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

#[Name('list_suppliers')]
#[Description('Suppliers of the organisation by name: address, e-mail, the IBAN only masked, BIC, customer number, note, whether active, what is still owed to them (open) and their number of invoices.')]
#[IsReadOnly]
class ListSuppliers extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/suppliers'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'active' => $schema->boolean()->description('only active (true) or switched off (false) suppliers'),
            'search' => $schema->string()->description('part of the name'),
        ];
    }
}
