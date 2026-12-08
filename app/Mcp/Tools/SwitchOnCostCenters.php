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

#[Name('switch_on_cost_centers')]
#[Description('Switches cost centres on (0.42): creates a cost centre for each series in create, moves the booking lines with an event in open periods onto the cost centre of their series (bookings that cannot be undone) and writes the audit log. Show the human cost_centers_switch_on_preview first and act only after their approval.')]
#[IsDestructive]
class SwitchOnCostCenters extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/cost-centers/switch-on'];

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
