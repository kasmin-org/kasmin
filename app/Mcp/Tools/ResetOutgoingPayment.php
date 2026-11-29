<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('reset_outgoing_payment')]
#[Description('Makes a matched or ignored outgoing line of the bank statement open again (a wrong match). Its bookings stay as they are; from then on the line is only suggested, never matched by itself. A booking made from the line is reversed separately if it was wrong.')]
class ResetOutgoingPayment extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/outgoing-payments/{line}/reset'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'line' => $schema->integer()->description('id of the line')->required(),
        ];
    }
}
