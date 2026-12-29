<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_mailing')]
#[Description('Deletes a mailing that was not sent: a draft or a prepared one, with its prepared mails. Ask the human first.')]
#[IsDestructive]
class DeleteMailing extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/mailings/{mailing}'];

    protected string $scope = 'mail:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['mailing' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('mailing id from list_mailings')->required(),
        ];
    }
}
