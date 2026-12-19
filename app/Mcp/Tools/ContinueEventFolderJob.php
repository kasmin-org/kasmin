<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('continue_event_folder_job')]
#[Description('Makes the next blocks of an event folder in the background (start_event_folder_job answered status "running") within the time limit of a request, with the rights of who started it. Answers the job; call again while it is running – the cron job also goes on by itself.')]
class ContinueEventFolderJob extends ApiTool
{
    public const ENDPOINT = ['POST', '/event-folder/jobs/{job}/continue'];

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
