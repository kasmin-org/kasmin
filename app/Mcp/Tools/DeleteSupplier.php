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

#[Name('delete_supplier')]
#[Description('Deletes a supplier (id or exact name) that has no invoices and no bookings; otherwise it is refused – switch it off with update_supplier instead.')]
#[IsDestructive]
class DeleteSupplier extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/accounting/suppliers/{supplier}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'supplier'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'supplier' => $schema->string()->description('id or exact name of the supplier')->required(),
        ];
    }
}
