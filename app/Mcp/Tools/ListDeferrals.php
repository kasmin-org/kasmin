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

#[Name('list_deferrals')]
#[Description('Deposits for later events: per event what is deferred on prepaid expenses and deferred income (with the real account and cost centre), the day Kasmin moves it into the period of the event (moves_on; null while that period does not exist) and whether it is held.')]
#[IsReadOnly]
class ListDeferrals extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/deferrals'];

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
