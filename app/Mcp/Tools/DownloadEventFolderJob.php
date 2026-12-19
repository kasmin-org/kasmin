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

#[Name('download_event_folder_job')]
#[Description('The finished event folder of a job of start_event_folder_job. A text with file_name, content_type, size and uri, then the file as an embedded resource (base64; at most 8 MB, larger files via REST). Needs health:read and the switch "Health data" of the token, and is refused while the organisation does not allow AI processing of all data; every download is recorded in the audit log. The health data go to the provider of the assistant: only on the explicit wish of the human. An error while it is being made or failed; after a day the file is deleted.')]
#[IsReadOnly]
class DownloadEventFolderJob extends ApiTool
{
    public const ENDPOINT = ['GET', '/event-folder/jobs/{job}/download'];

    protected string $scope = 'events:read';

    /** @var list<string> */
    protected array $alsoNeeds = ['health:read'];

    /** Package 05: the file over MCP with the rights of REST. */
    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request), ['job' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the job (start_event_folder_job)')->required(),
        ];
    }
}
