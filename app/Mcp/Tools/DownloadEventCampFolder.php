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

#[Name('download_event_camp_folder')]
#[Description('The camp folder of an event at once (up to 30 participants, or of one participant): one confidential page per participant with emergency contacts and safety sheet. A text with file_name, content_type, size and uri, then the file as an embedded resource (base64; at most 8 MB, larger files via REST). Needs health:read and the switch "Health and safety data" of the token, and is refused while the organisation does not allow AI processing of all data; every download is recorded in the audit log. The health data go to the provider of the assistant: only on the explicit wish of the human. A larger camp: start_camp_folder, then download_camp_folder.')]
#[IsReadOnly]
class DownloadEventCampFolder extends ApiTool
{
    public const ENDPOINT = ['GET', '/events/{event}/camp-folder'];

    protected string $scope = 'events:read';

    /** @var list<string> */
    protected array $alsoNeeds = ['health:read'];

    /** Package 05: the file over MCP with the rights of REST. */
    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
            'person' => $schema->string()->description('only the page of this participant: public id'),
        ];
    }
}
