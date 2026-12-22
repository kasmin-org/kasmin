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

#[Name('get_statistics')]
#[Description('Statistics of one event (default: the next event with participants): age distribution, age groups for activities and participants per year; with finance:read also income, discounts and – while the accounting is used – the costs from the bookings that name the event, per expense account; with people:read the members on a day by type (members for the duration of an event only with event_members). Counts only, no names.')]
#[IsReadOnly]
class GetStatistics extends ApiTool
{
    public const ENDPOINT = ['GET', '/statistics'];

    protected string $scope = 'events:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('event id'),
            'members_on' => $schema->string()->description('day of the member figures, YYYY-MM-DD (default today); with members_until the first day of a period'),
            'members_until' => $schema->string()->description('last day of a period: members at any time from members_on to this day, e.g. a whole year'),
            'event_members' => $schema->boolean()->description('also count members for the duration of an event (default false)'),
            'role' => $schema->string()->description('participants (default: the roles of the kind participant), all, or one role of the event by its id or exact name'),
            'groups' => $schema->integer()->description('number of age groups, default 3'),
        ];
    }
}
