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

#[Name('get_event_folder_job')]
#[Description('How far an event folder in the background is (start_event_folder_job): status running, done, failed or expired (the file is deleted a day after it was finished), block of blocks, participants, pages, participants without a form with health data, when it expires and file_available. Counts only, no names or health data.')]
#[IsReadOnly]
class GetEventFolderJob extends ApiTool
{
    public const ENDPOINT = ['GET', '/event-folder/jobs/{job}'];

    protected string $scope = 'events:read';

    /** @var list<string> */
    protected array $alsoNeeds = ['health:read'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['job' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the job (start_event_folder_job)')->required(),
        ];
    }
}
