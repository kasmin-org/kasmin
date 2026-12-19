<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_own_list')]
#[Description('Changes an own list (id or exact name) for all events; only what is given changes. "columns" is always the whole list: what is left out is gone from it.')]
class UpdateOwnList extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/own-lists/{list}'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'list'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'list' => $schema->string()->description('id or exact name of the list, see list_own_lists')->required(),
            'name' => $schema->string()->description('name of the list, unique'),
            'columns' => $schema->array()->items($schema->string())->description('keys of all columns in their order, see "columns" of list_own_lists'),
            'kind' => $schema->string()->enum(['all', 'participant', 'team'])->description('who is on the list'),
            'only_filled' => $schema->boolean()->description('only people with something to report; who has not answered yet stays on the list'),
            'confidential' => $schema->boolean()->description('only for who may see health data; with a confidential column the list is confidential in any case'),
        ];
    }
}
