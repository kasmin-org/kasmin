<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use App\Support\Import\PeopleImporter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('import_preview')]
#[Description('Dry run of an import of people with their legal guardians: per row create/update/error, plus suggestions which rows belong to one family (to recognise the same legal guardians). Changes nothing. Show the result to a human before importing. The answer has a preview_id: import_people takes it instead of sending the rows again. complete false: call again with preview_id and from = checked_to + 1 for the rest. only_problems and limit keep the answer short.')]
#[IsReadOnly]
class ImportPreview extends ApiTool
{
    public const ENDPOINT = ['POST', '/imports/people/preview'];

    protected string $scope = 'import:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/imports/people/preview';

        return $this->call('POST', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->string()->description('name of the source system: lowercase letters, digits, _ . - (e.g. webling or old-list); the same for every part of one file. Required with rows'),
            'rows' => $schema->array()->items($schema->object())->description('rows (at most 5000), each an object with these columns – '.PeopleImporter::columnsText()),
            'preview_id' => $schema->string()->description('instead of source and rows: an earlier dry run, to go on with from'),
            'from' => $schema->integer()->description('check from this row on (1 = the first)'),
            'only_problems' => $schema->boolean()->description('only rows with an error or a message'),
            'limit' => $schema->integer()->description('at most so many rows in the answer (the summary counts all)'),
        ];
    }
}
