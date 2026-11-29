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

#[Name('get_calendar_addresses')]
#[Description('The public addresses of the calendar: the iCal feed to subscribe to and the list of dates to embed on the website of the organisation (with ?embed=1, for the websites allowed in the settings), for all public events and per series.')]
#[IsReadOnly]
class GetCalendarAddresses extends ApiTool
{
    public const ENDPOINT = ['GET', '/calendar'];

    protected string $scope = 'events:read';

    public function handle(Request $request): Response
    {
        return $this->call('GET', '/calendar');
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
