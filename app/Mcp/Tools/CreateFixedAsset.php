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

#[Name('create_fixed_asset')]
#[Description('Registers a fixed asset, depreciated by months from its acquisition on at every closing. acquisition existing: the purchase is already booked (also the opening booking); booking: Kasmin books it now from paid_from. Bought with a supplier invoice? Use create_supplier_invoice on the asset account instead. Show the human the data first.')]
#[IsDestructive]
class CreateFixedAsset extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/assets'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('name, e.g. Tent Big top')->required(),
            'acquired_on' => $schema->string()->description('date of the purchase YYYY-MM-DD')->required(),
            'cost' => $schema->number()->description('cost in euro')->required(),
            'useful_life_years' => $schema->integer()->description('useful life in years, 1 to 100')->required(),
            'account' => $schema->string()->description('asset account: id, exact name or account number (default the equipment)'),
            'depreciation_account' => $schema->string()->description('expense account of the depreciation (default Depreciation)'),
            'cost_center' => $schema->string()->description('cost centre the depreciation is booked on: id or exact name'),
            'acquisition' => $schema->string()->description('existing (already booked, the default) or booking (book it now)'),
            'paid_from' => $schema->string()->description('with booking: bank or cash account, id, name, or "bank" / "cash"'),
            'opening_value' => $schema->number()->description('only for an asset bought before the first period: its book value on the first day'),
            'note' => $schema->string()->description('note'),
        ];
    }
}
