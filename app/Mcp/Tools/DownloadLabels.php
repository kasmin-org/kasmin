<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('download_labels')]
#[Description('Address labels as a PDF: of people (public ids), of the members of a group, or of the letters waiting to be printed (letters true, needs mail:read or finance:read as well); at most 200 labels per part (labels_total, labels_parts, labels_missing = people without an address). A text with file_name, content_type, size and uri, then the file as an embedded resource (base64; at most 8 MB, larger files via REST). The addresses go to the provider of the assistant: only when the human asks for the file.')]
#[IsReadOnly]
class DownloadLabels extends ApiTool
{
    public const ENDPOINT = ['GET', '/labels'];

    protected string $scope = 'people:read';

    /** Package 05: the file over MCP with the rights of REST. */
    protected bool $givesFile = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->callFileEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'people' => $schema->array()->items($schema->string())->description('public ids of the people'),
            'group' => $schema->integer()->description('instead: id of a group, its members'),
            'letters' => $schema->boolean()->description('instead: the recipients of the letters waiting to be printed'),
            'layout' => $schema->string()->enum(['3x8', '3x7', '2x8', '2x7'])->description('the sheet (default 3x8)'),
            'start' => $schema->integer()->description('the first free label of a sheet used in part (default 1)'),
            'part' => $schema->integer()->description('the part, from 1 (default 1)'),
            'merge' => $schema->boolean()->description('people or group: one label per address with all names, a child\'s label goes to its legal guardian (default false)'),
        ];
    }
}
