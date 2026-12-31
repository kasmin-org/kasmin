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

#[Name('list_bad_addresses')]
#[Description('E-mail addresses that came back as not existing, newest first, with the person and the reason. Mailings leave them out. marked_by_mistake is true when the mail server refused the sender or the mail, not the address: these can be cleared with clear_bad_address.')]
#[IsReadOnly]
class ListBadAddresses extends ApiTool
{
    public const ENDPOINT = ['GET', '/bad-addresses'];

    protected string $scope = 'mail:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
        ];
    }
}
