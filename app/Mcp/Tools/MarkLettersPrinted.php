<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mark_letters_printed')]
#[Description('Marks letters of the print queue as printed (they leave "To print"), or with printed false puts printed letters back. Only after the human says they are printed and sent.')]
class MarkLettersPrinted extends ApiTool
{
    public const ENDPOINT = ['POST', '/letters/printed'];

    protected string $scope = 'mail:write';

    /** The letters about invoices with the finance scope alone (F2, 0.37), as in REST. */
    protected string $orScope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'ids' => $schema->array()->items($schema->integer())->description('ids of the letters (list_letters)')->required(),
            'printed' => $schema->boolean()->description('true (default): printed; false: back into the queue'),
        ];
    }
}
