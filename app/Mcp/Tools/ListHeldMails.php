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

#[Name('list_held_mails')]
#[Description('The mails and letters that wait for the approval of a human before they are sent – what tokens with "Send mails only after approval" set off –, with their text and what has changed since.')]
#[IsReadOnly]
class ListHeldMails extends ApiTool
{
    public const ENDPOINT = ['GET', '/held-mails'];

    protected string $scope = 'mail:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
