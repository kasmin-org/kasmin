<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_own_list')]
#[Description('Creates an own list (e.g. "Driving licence"): every event has it from then on, with its own participants. The columns are named by their keys from list_own_lists, in their order; begin with first_name and last_name. A list with a confidential column (health, identity) is confidential by itself.')]
class CreateOwnList extends ApiTool
{
    public const ENDPOINT = ['POST', '/own-lists'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('name of the list, unique')->required(),
            'columns' => $schema->array()->items($schema->string())->description('keys of the columns in their order, see "columns" of list_own_lists, e.g. first_name, last_name, field:3, question:7:allergies')->required(),
            'kind' => $schema->string()->enum(['all', 'participant', 'team'])->description('who is on the list: all (default), participant or team'),
            'only_filled' => $schema->boolean()->description('only people with something to report; who has not answered yet stays on the list with "Still missing"'),
            'confidential' => $schema->boolean()->description('only for who may see health data, every read in the audit log'),
        ];
    }
}
