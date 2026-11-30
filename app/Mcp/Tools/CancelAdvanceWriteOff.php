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

#[Name('cancel_advance_write_off')]
#[Description('Cancels the write-off of a settled advance (e.g. the receipt was found after all): the write-off is booked the other way round today, the advance is open again by the amount and can be settled anew. With the four-eyes principle on, not by the person who has the advance or who handed it out. Show the human what will be booked and ask first.')]
#[IsDestructive]
class CancelAdvanceWriteOff extends ApiTool
{
    public const ENDPOINT = ['POST', '/advances/{advance}/write-off/cancel'];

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
