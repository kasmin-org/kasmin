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

#[Name('delete_organisation')]
#[Description('Deletes an organisation of the address book (id or exact name) that has no invoices, supplier invoices, payments and bookings; otherwise it is refused – switch it off with update_organisation instead.')]
#[IsDestructive]
class DeleteOrganisation extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/organisations/{organisation}'];

    protected string $scope = 'finance:write';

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
