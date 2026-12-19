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

#[Name('list_person_fields')]
#[Description('Lists the custom fields of people (e.g. member number, passport valid until, size of the uniform) with id, name, type, choices (id, label, with_text, means_none, active), whether several can be chosen, whether required or unique, who sees and edits them, the scopes their values need, the reminder before a date expires and the format of an automatic number.')]
#[IsReadOnly]
class ListPersonFields extends ApiTool
{
    public const ENDPOINT = ['GET', '/person-fields'];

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
