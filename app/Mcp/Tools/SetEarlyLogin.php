<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('set_early_login')]
#[Description('Lets a child log in before the minimum age of the settings (allowed: true) or withdraws it (allowed: false; the child is logged out everywhere). This differs from the global setting: only on the explicit wish of the human. Refused for people who have reached the minimum age.')]
class SetEarlyLogin extends ApiTool
{
    public const ENDPOINT = ['POST', '/people/{person}/login/early'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
            'allowed' => $schema->boolean()->description('true: may log in before the minimum age; false: withdraw it')->required(),
        ];
    }
}
