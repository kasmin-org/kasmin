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

#[Name('cancel_advance')]
#[Description('Cancels an advance handed out by mistake (e.g. booked as paid too much for the wrong person) while it has no receipts, returns or write-off: the handing out is booked the other way round today, a line of the bank statement it confirmed is open again and the advance is closed (cancelled_on). Show the human what will be booked and ask first.')]
#[IsDestructive]
class CancelAdvance extends ApiTool
{
    public const ENDPOINT = ['POST', '/advances/{advance}/cancel'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['advance' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('advance id from list_advances')->required(),
        ];
    }
}
