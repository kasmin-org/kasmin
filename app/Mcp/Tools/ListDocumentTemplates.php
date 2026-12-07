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

#[Name('list_document_templates')]
#[Description('The templates of invoices and letters (package 20): id, name, kind (invoice or letter), design, what each is used for (invoice, membership, event, reminder, credit_note, letter) and whether it is a standard template as Kasmin made it.')]
#[IsReadOnly]
class ListDocumentTemplates extends ApiTool
{
    public const ENDPOINT = ['GET', '/document-templates'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->call('GET', '/document-templates', []);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
