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

#[Name('list_event_lists')]
#[Description('The lists of an event this token may read, with key and title: the built-in ones that have something to show (participants, attendance, figures, contacts, bus, groups, birthdays, answers, missing …) and the own lists of the organisation (own: true, key = id; see list_own_lists). Confidential lists (emergency contacts, changes, own lists with health data) are only listed with the permission health:read, with the switch "Health and safety data" of the token, and only while the organisation allows AI processing of all data.')]
#[IsReadOnly]
class ListEventLists extends ApiTool
{
    public const ENDPOINT = ['GET', '/events/{event}/lists'];

    protected string $scope = 'events:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
        ];
    }
}
