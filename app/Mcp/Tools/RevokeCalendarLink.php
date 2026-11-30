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

#[Name('revoke_calendar_link')]
#[Description('Ends the secret link of the personal calendar feed of a person, e.g. because it was passed on; the person can make a new one in the portal. Ask the human first.')]
#[IsDestructive]
class RevokeCalendarLink extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/people/{person}/calendar-link'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('id of the person')->required(),
        ];
    }
}
