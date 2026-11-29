<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_fixed_asset')]
#[Description('Changes a fixed asset: name, note, cost_center and depreciation_account always; acquired_on, cost and account only while Kasmin booked nothing for the acquisition; useful_life_years and opening_value only while no depreciation is booked. Fields named in clear are emptied.')]
class UpdateFixedAsset extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/accounting/assets/{asset}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['note', 'opening_value']));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'asset' => $schema->integer()->description('id of the asset')->required(),
            'name' => $schema->string()->description('name'),
            'acquired_on' => $schema->string()->description('date of the purchase YYYY-MM-DD'),
            'cost' => $schema->number()->description('cost in euro'),
            'useful_life_years' => $schema->integer()->description('useful life in years'),
            'account' => $schema->string()->description('asset account'),
            'depreciation_account' => $schema->string()->description('expense account of the depreciation'),
            'cost_center' => $schema->string()->description('cost centre'),
            'opening_value' => $schema->number()->description('book value at the start of the accounting'),
            'note' => $schema->string()->description('note'),
            'clear' => $schema->array()->items($schema->string())->description('optional fields to empty: note, opening_value'),
        ];
    }
}
