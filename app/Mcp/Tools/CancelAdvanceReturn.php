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

#[Name('cancel_advance_return')]
#[Description('Cancels a return of an advance that was recorded by mistake (only in Kasmin, no money moved back): the booking is booked the other way round today and the advance is open again by the amount, also a settled one. Not for money that really came back. entry is the id of the return in list_advances (returns). Show the human what will be booked and ask first.')]
#[IsDestructive]
class CancelAdvanceReturn extends ApiTool
{
    public const ENDPOINT = ['POST', '/advances/{advance}/returns/{entry}/cancel'];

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
            'entry' => $schema->integer()->description('id of the return (returns of the advance in list_advances)')->required(),
        ];
    }
}
