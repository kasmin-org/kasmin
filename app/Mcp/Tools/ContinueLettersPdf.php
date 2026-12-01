<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('continue_letters_pdf')]
#[Description('Makes the next blocks of a letters PDF in the background (start_letters_pdf answered status "running") within the time limit of a request, with the rights of who started it. Answers the job; call again while it is running – the cron job also goes on by itself.')]
class ContinueLettersPdf extends ApiTool
{
    public const ENDPOINT = ['POST', '/letters/jobs/{job}/continue'];

    protected string $scope = 'mail:read';

    protected string $orScope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['job' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the job (start_letters_pdf)')->required(),
        ];
    }
}
