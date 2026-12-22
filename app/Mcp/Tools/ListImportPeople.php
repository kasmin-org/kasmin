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

#[Name('list_import_people')]
#[Description('The people of an import batch with their person id and the source_id of their row (created or updated) – use it after import_people to go on with the right people (memberships, registrations) instead of searching by name. Legal guardians the import created or found have no source_id. In pages.')]
#[IsReadOnly]
class ListImportPeople extends ApiTool
{
    public const ENDPOINT = ['GET', '/imports/{batch}/people'];

    protected string $scope = 'import:write';

    protected array $alsoNeeds = ['people:read'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['batch' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('batch id, from import_people or list_imports')->required(),
            'page' => $schema->integer()->description('page number'),
            'per_page' => $schema->integer()->description('people per page, default 50, at most 200'),
        ];
    }
}
