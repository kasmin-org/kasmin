<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use App\Support\Dashboard\BlockTypes;
use App\Support\Dashboard\Dashboards;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_dashboard_layout')]
#[Description('Sets a whole area of the dashboard: personal (people:write; the one of the owner of the token) or general (settings:write; everybody in the admin interface sees it). "blocks" is always the whole list: read it with get_dashboard_layout first, a block that is left out is gone. A block with its id keeps what is not given. To tick a to-do, send the block with all items. "standard": true restores the blocks the area begins with.')]
class UpdateDashboardLayout extends ApiTool
{
    public const ENDPOINT = ['PUT', '/dashboard/layout/{area}'];

    protected string $scope = 'people:write';

    protected string $orScope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'area' => $schema->string()->enum(Dashboards::AREAS)->description('general or personal')->required(),
            'blocks' => $schema->array()->items($schema->object([
                'id' => $schema->string()->description('of a block that stays'),
                'type' => $schema->string()->enum(array_keys(BlockTypes::ALL))->required(),
                'x' => $schema->integer()->description('first column, 0 to 11'), 'y' => $schema->integer()->description('first row, from 0'),
                'w' => $schema->integer()->description('columns, 3 to 12'), 'h' => $schema->integer()->description('rows, 3 to 60; left out: as high as the content'),
                'fit' => $schema->boolean()->description('as high as the content'),
                'settings' => $schema->object()->description('title for every type; text: html; notes: text; todo: items [{text, done}]; links: items [{label, url}]; birthdays: group (id), days, limit; calendar and registrations: days, limit; counter: count (members, people, group), group, subgroups; news: limit'),
            ]))->description('all blocks of the area, at most 20'),
            'standard' => $schema->boolean()->description('true: the standard blocks again, instead of "blocks"'),
        ];
    }
}
