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

#[Name('write_off_deferrals')]
#[Description('Books everything deferred for an event into the result now, on its real accounts and cost centres – e.g. the lost deposit of a cancelled event. Needs approvals:decide in addition to finance:write. Final, it cannot be undone: show the human the amounts of list_deferrals and ask first.')]
#[IsDestructive]
class WriteOffDeferrals extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/deferrals/{event}/write-off'];

    protected string $scope = 'finance:write';

    /** Booking deposits into the result is a decision about money (PA2): approvals:decide, as in the REST API. */
    protected array $alsoNeeds = ['approvals:decide'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('public id of the event')->required(),
            'date' => $schema->string()->description('day of the booking, YYYY-MM-DD, in an open period (default today; not before the latest booking of the deposit)'),
            'reason' => $schema->string()->description('why, e.g. "camp cancelled, the deposit is lost"')->required(),
        ];
    }
}
