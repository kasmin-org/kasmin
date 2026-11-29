<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('copy_event_flat_rates')]
#[Description('Copies the flat rates of the latest event of the same series into this event (only names it does not have yet); they can be changed afterwards with save_event_flat_rates. The answer names the event they came from.')]
class CopyEventFlatRates extends ApiTool
{
    public const ENDPOINT = ['POST', '/events/{event}/flat-rates/copy'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['event' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('event id')->required(),
        ];
    }
}
