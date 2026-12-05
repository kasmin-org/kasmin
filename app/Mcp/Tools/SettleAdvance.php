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

#[Name('settle_advance')]
#[Description('Settles an advance once its receipts are decided: returned is what the person gives back now (0 if nothing). A rest after that is written off as an expense and needs write_off_reason (optional write_off_account, write_off_cost_center) – writing off needs approvals:decide in addition to finance:write; receipts above the advance become an approved expense claim. To keep a rest open, use record_advance_return instead. Show the human what will be booked and ask first.')]
#[IsDestructive]
class SettleAdvance extends ApiTool
{
    public const ENDPOINT = ['POST', '/advances/{advance}/settle'];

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
            'returned' => $schema->number()->description('amount in euro the person gives back now, at most what is open')->required(),
            'account' => $schema->string()->description('id of the bank or cash account it went into, or "bank" or "cash" (needed when returned is more than 0)'),
            'date' => $schema->string()->description('day of the settlement YYYY-MM-DD')->required(),
            'write_off_reason' => $schema->string()->description('why the rest that does not come back is written off as an expense (needed when returned is less than what is open)'),
            'write_off_account' => $schema->string()->description('expense account of the write-off: id or exact name (default: other expenses)'),
            'write_off_cost_center' => $schema->string()->description('cost centre of the write-off: id or exact name (default: the cost centre of the receipts)'),
        ];
    }
}
