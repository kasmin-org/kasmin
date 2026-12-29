<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('start_event_folder_job')]
#[Description('Starts the event folder of an event in the background: one confidential page per participant with emergency contacts and the forms with health data, made in blocks of 30 participants within the time limit of a request and joined into one file. Needs health:read and the switch "Health data" of the token, and is refused while the organisation does not allow AI processing of all data. Answers the job (id, status running or done, block of blocks, pages); call continue_event_folder_job while it is running – the cron job also goes on by itself. The same event while a job runs gives that job. The file: download_event_folder_job when it is done (the health data then go to the provider of the assistant: only on the explicit wish of the human).')]
class StartEventFolderJob extends ApiTool
{
    public const ENDPOINT = ['POST', '/events/{event}/folder/jobs'];

    protected string $scope = 'events:read';

    /** @var list<string> */
    protected array $alsoNeeds = ['health:read'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
        ];
    }
}
