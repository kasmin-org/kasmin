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

#[Name('record_advance_return')]
#[Description('Books money a person gave back of an open advance, into a bank or cash account; the advance stays open with the rest until settle_advance. Several returns are possible, never more than is open. Give each return a reference (e.g. the number of the cash receipt): a call repeated with the same reference books nothing twice. Show the human the amount and ask first.')]
#[IsDestructive]
class RecordAdvanceReturn extends ApiTool
{
    public const ENDPOINT = ['POST', '/advances/{advance}/returns'];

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
            'amount' => $schema->number()->description('amount in euro the person gave back, at most what is open')->required(),
            'account' => $schema->string()->description('id of the bank or cash account it went into, or "bank" or "cash"')->required(),
            'date' => $schema->string()->description('day of the return YYYY-MM-DD')->required(),
            'reference' => $schema->string()->description('a reference unique for this advance, e.g. the number of the cash receipt; the same reference again books nothing a second time'),
        ];
    }
}
