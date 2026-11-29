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

#[Name('dispose_fixed_asset')]
#[Description('Takes a fixed asset out of the books on a day (sold, given away, broken, lost): books the depreciation of the period up to then, the rest of the book value as an expense and proceeds of a sale as income. Show the human the book value first.')]
#[IsDestructive]
class DisposeFixedAsset extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/assets/{asset}/dispose'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'asset' => $schema->integer()->description('id of the asset')->required(),
            'date' => $schema->string()->description('day of the disposal YYYY-MM-DD')->required(),
            'proceeds' => $schema->number()->description('proceeds of a sale in euro'),
            'account' => $schema->string()->description('with proceeds: the bank or cash account they came into (id, name, or "bank" / "cash")'),
            'note' => $schema->string()->description('what happened'),
        ];
    }
}
