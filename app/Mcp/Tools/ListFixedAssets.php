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

#[Name('list_fixed_assets')]
#[Description('The fixed assets of the organisation (tents, a projector …): acquisition date, cost, useful life, accounts, cost centre, how the acquisition was booked, the book value today and at the start of the accounting by the plan (straight-line by months), disposal.')]
#[IsReadOnly]
class ListFixedAssets extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/assets'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'disposed' => $schema->boolean()->description('only disposed (true) or those in use (false)'),
            'account' => $schema->string()->description('only on this asset account: id, exact name or account number'),
        ];
    }
}
