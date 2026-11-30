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

#[Name('get_calendar_link')]
#[Description('Whether a person has a secret link for its personal calendar feed (own registrations, those of its children, events it organises or leads), since when and when a calendar program last used it. The link itself is never shown.')]
#[IsReadOnly]
class GetCalendarLink extends ApiTool
{
    public const ENDPOINT = ['GET', '/people/{person}/calendar-link'];

    protected string $scope = 'people:read';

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
