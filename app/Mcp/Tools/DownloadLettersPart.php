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

#[Name('download_letters_part')]
#[Description('The letters of the print queue as one PDF at once, for window envelopes with their invoices, in parts of 40 letters (letters_total, letters_parts; part chooses one). A text with file_name, content_type, size and uri, then the file as an embedded resource (base64; at most 8 MB, larger files via REST). It holds names, addresses, letters and invoices and goes to the provider of the assistant: only when the human asks for the file. Marks nothing (mark_letters_printed). More letters in one file: start_letters_pdf.')]
#[IsReadOnly]
class DownloadLettersPart extends ApiTool
{
    public const ENDPOINT = ['GET', '/letters/pdf'];

    protected string $scope = 'mail:read';

    protected string $orScope = 'finance:read';

    /** Package 05: the file over MCP with the rights of REST. */
    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'ids' => $schema->array()->items($schema->integer())->description('ids of the letters (list_letters); default: all waiting'),
            'part' => $schema->integer()->description('the part of 40 letters, from 1 (default 1)'),
        ];
    }
}
