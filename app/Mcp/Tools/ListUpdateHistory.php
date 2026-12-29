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

#[Name('list_update_history')]
#[Description('The updates of Kasmin on this installation, newest first: date, from which version to which, how (automatic, self_update, manual), done or failed, and the lines of the report (it can name people).')]
#[IsReadOnly]
class ListUpdateHistory extends ApiTool
{
    public const ENDPOINT = ['GET', '/system/updates'];

    protected string $scope = 'audit:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()->description('how many entries (1–500, default 100)'),
        ];
    }
}
