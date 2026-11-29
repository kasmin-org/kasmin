<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('hold_deferrals')]
#[Description('Holds the deposits of an event (hold true, e.g. the event is cancelled): Kasmin no longer moves them into the period of the event. hold false takes the hold back; they are moved at once if that period has begun. Ask the human first.')]
class HoldDeferrals extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/deferrals/{event}/hold'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request) + ['hold' => (bool) $request->get('hold')]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('public id of the event')->required(),
            'hold' => $schema->boolean()->description('true: hold, false: take the hold back')->required(),
        ];
    }
}
