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

#[Name('whoami')]
#[Description('Shows the token in use: its name, permissions (scopes), expiry and the person it acts for, and what the organisation has switched on (features: accounting, cost_centers, funds, budgets, expenses, balance_sheet, letters, children), the level of AI processing and whether the mails of this token wait for an approval (hold_mails). Tools of a function that is switched off are not listed; after update_settings reload the list of the tools.')]
#[IsReadOnly]
class WhoAmI extends ApiTool
{
    public const ENDPOINT = ['GET', '/me'];

    protected string $scope = '';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/me';

        return $this->call('GET', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [

        ];
    }
}
