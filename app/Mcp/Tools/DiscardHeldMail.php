<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('discard_held_mail')]
#[Description('Discards a mail that waits for an approval: it is never sent.')]
class DiscardHeldMail extends ApiTool
{
    public const ENDPOINT = ['POST', '/held-mails/{mail}/discard'];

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
