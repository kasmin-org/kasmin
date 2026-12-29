<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('import_people')]
#[Description('Imports rows as one batch (same columns as import_preview) – best by the preview_id of the dry run the human approved, instead of the rows. Rows with the same source and source_id update instead of duplicating, so a file can be imported again. A long import works in blocks: status "running" with stats.done of stats.rows – go on with continue_import. Afterwards list_import_people gives the person id of every source_id.')]
class ImportPeople extends ApiTool
{
    public const ENDPOINT = ['POST', '/imports/people'];

    protected string $scope = 'import:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/imports/people';

        return $this->call('POST', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'preview_id' => $schema->string()->description('the dry run the human approved (import_preview); then no rows'),
            'source' => $schema->string()->description('name of the source system, as in the dry run; required with rows'),
            'rows' => $schema->array()->items($schema->object())->description('rows, see import_preview; not with preview_id'),
        ];
    }
}
