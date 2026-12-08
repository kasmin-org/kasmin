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

#[Name('cost_centers_switch_on_preview')]
#[Description('What switching cost centres on later would do (0.42): every event series with the cost centre it gets (create: a new one for a series without), the booking lines with an event in open periods that move from the standard cost centre onto it and their sums. Changes nothing; show it to the human before switch_on_cost_centers.')]
#[IsReadOnly]
class CostCentersSwitchOnPreview extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/cost-centers/switch-on'];

    protected string $scope = 'settings:write';

    protected string $orScope = 'finance:write'; // N5: a switch of the accounting settings

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'create' => $schema->array()->items($schema->integer())->description('ids of the series without a cost centre that get one (default: all of them; [] none)'),
        ];
    }
}
