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

#[Name('get_opening_balance')]
#[Description('Shows the opening balance sheet: what the organisation had and owed on the first day of the accounting, per account of the assets and liabilities and per fund (key, side, amount; automatic: open items Kasmin finds in the documents, read only), with the totals of both sides, the difference, the start day and whether it can still be changed (first period open).')]
#[IsReadOnly]
class GetOpeningBalance extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/opening-balance'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
