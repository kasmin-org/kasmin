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

#[Name('remove_mailing_file')]
#[Description('Takes a file off the draft of a mailing again.')]
#[IsDestructive]
class RemoveMailingFile extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/mailings/{mailing}/files/{file}'];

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
            'file' => $schema->string()->description('name of the file as get_mailing shows it in files')->required(),
        ];
    }
}
