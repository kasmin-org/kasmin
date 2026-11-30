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

#[Name('get_login')]
#[Description('The login of a person: whether it may log in now and if not why (locked, no_address = no e-mail address with the purpose login, too_young = below the minimum age of the settings), its login addresses and whether they are confirmed, the last login, the second factor, whether an emergency lock is on (its reason is not given to AI assistants), and an early login of a child.')]
#[IsReadOnly]
class GetLogin extends ApiTool
{
    public const ENDPOINT = ['GET', '/people/{person}/login'];

    protected string $scope = 'people:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
        ];
    }
}
