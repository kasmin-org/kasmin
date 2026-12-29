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

#[Name('get_dashboard_layout')]
#[Description('How the dashboard is arranged: the blocks of the general area (everybody in the admin interface sees it) and, only with notes:read, of the personal area of the owner of the token (private notes and to-dos; else null), with their place on a grid of 12 columns, size and settings (texts, notes, to-dos, links), and in "types" every kind of block to add. The figures the blocks show: get_dashboard.')]
#[IsReadOnly]
class GetDashboardLayout extends ApiTool
{
    public const ENDPOINT = ['GET', '/dashboard/layout'];

    protected string $scope = 'people:read';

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
