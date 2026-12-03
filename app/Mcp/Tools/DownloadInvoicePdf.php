<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('download_invoice_pdf')]
#[Description('The PDF of an invoice (or credit note) as the family gets it. A text with file_name, content_type, size and uri, then the file as an embedded resource (base64; at most 8 MB, larger files via REST). It holds names, the address and the amounts and goes to the provider of the assistant: only when the human asks for the file; the data of the invoice is in get_invoice.')]
#[IsReadOnly]
class DownloadInvoicePdf extends ApiTool
{
    public const ENDPOINT = ['GET', '/invoices/{invoice}/pdf'];

    protected string $scope = 'finance:read';

    /** Package 05: the file over MCP with the rights of REST. */
    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request), ['invoice' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the invoice')->required(),
        ];
    }
}
