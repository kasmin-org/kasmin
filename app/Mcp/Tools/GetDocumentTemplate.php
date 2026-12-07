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

#[Name('get_document_template')]
#[Description('One template of invoices or letters with its page settings (font, margins in mm, header, footer), its blocks in order (type and settings) and the problems the editor shows (e.g. no IBAN for a QR code).')]
#[IsReadOnly]
class GetDocumentTemplate extends ApiTool
{
    public const ENDPOINT = ['GET', '/document-templates/{id}'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['id' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the template')->required(),
        ];
    }
}
