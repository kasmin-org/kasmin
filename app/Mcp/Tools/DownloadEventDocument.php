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

#[Name('download_event_document')]
#[Description('One document of an event (list_event_documents), e.g. the packing list: PDF or picture as it was uploaded. A text with file_name, content_type, size and uri, then the file as an embedded resource (base64; at most 8 MB, larger files via REST). The file goes to the provider of the assistant: only when the human asks for it.')]
#[IsReadOnly]
class DownloadEventDocument extends ApiTool
{
    public const ENDPOINT = ['GET', '/event-documents/{document}/download'];

    protected string $scope = 'events:read';

    /** Package 05: the file over MCP with the rights of REST. */
    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request), ['document' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the document (list_event_documents)')->required(),
        ];
    }
}
