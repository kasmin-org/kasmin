<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('ignore_outgoing_payment')]
#[Description('Takes an outgoing line of the bank statement out of the open list without a booking, with the reason – for a line that needs no booking in Kasmin, e.g. from before the start of the accounting. reset_outgoing_payment undoes it.')]
class IgnoreOutgoingPayment extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/outgoing-payments/{line}/ignore'];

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
            'reason' => $schema->string()->description('why the line needs no booking')->required(),
        ];
    }
}
