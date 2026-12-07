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

#[Name('preview_document_template')]
#[Description('The PDF of a template as embedded resource, with made-up sample data (variant open, paid or credit_note; currency EUR or CHF). With "invoice" (id) a template of invoices is filled with that real invoice instead – it then holds a name, an address and amounts and goes to the provider of the assistant: only when the human asks for it.')]
#[IsReadOnly]
class PreviewDocumentTemplate extends ApiTool
{
    public const ENDPOINT = ['GET', '/document-templates/{id}/preview'];

    protected string $scope = 'finance:read';

    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request), ['id' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the template')->required(),
            'variant' => $schema->string()->enum(['open', 'paid', 'credit_note'])->description('sample shown (invoices); default open'),
            'currency' => $schema->string()->enum(['EUR', 'CHF'])->description('currency of the sample invoice'),
            'invoice' => $schema->integer()->description('id of a real invoice to fill the template with (templates of invoices only)'),
        ];
    }
}
