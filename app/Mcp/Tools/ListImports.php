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

#[Name('list_imports')]
#[Description('Import batches with statistics, the newest first, in pages. list_import_people gives the people of one batch with their ids.')]
#[IsReadOnly]
class ListImports extends ApiTool
{
    public const ENDPOINT = ['GET', '/imports'];

    protected string $scope = 'import:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/imports';

        return $this->call('GET', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->description('page number'),
            'per_page' => $schema->integer()->description('batches per page, default 50, at most 200'),
        ];
    }
}
