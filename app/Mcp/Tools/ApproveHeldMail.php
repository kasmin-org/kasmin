<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('approve_held_mail')]
#[Description('Sends a mail that waits for an approval (a letter goes to the print queue). Only after a human has read the text and agreed.')]
class ApproveHeldMail extends ApiTool
{
    public const ENDPOINT = ['POST', '/held-mails/{mail}/approve'];

    protected string $scope = 'mail:write';

    protected array $alsoNeeds = ['approvals:decide'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['mail' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id from list_held_mails')->required(),
        ];
    }
}
