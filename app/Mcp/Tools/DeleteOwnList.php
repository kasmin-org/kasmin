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

#[Name('delete_own_list')]
#[Description('Deletes an own list (id or exact name) for all events. The fields and their answers stay.')]
#[IsDestructive]
class DeleteOwnList extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/own-lists/{list}'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'list'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'list' => $schema->string()->description('id or exact name of the list')->required(),
        ];
    }
}
