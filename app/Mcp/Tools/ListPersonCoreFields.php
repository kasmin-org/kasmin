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

#[Name('list_person_core_fields')]
#[Description('Lists the fixed fields of a person (first_name, last_name, birth_date, gender, email, mobile, address, country) in their order, with name, section, whether the administration and the portal show them, required, what Kasmin needs them for and what stops working when one is hidden.')]
#[IsReadOnly]
class ListPersonCoreFields extends ApiTool
{
    public const ENDPOINT = ['GET', '/person-core-fields'];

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
