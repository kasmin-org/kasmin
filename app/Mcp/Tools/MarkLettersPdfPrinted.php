<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mark_letters_pdf_printed')]
#[Description('Marks the letters of a finished letters PDF (start_letters_pdf) as printed: exactly the letters in the file that still wait to be printed, not those added to the queue since; once per file (called again: changed 0, already_marked true). Only after the human says the file is printed. Not for address labels.')]
class MarkLettersPdfPrinted extends ApiTool
{
    public const ENDPOINT = ['POST', '/letters/jobs/{job}/printed'];

    protected string $scope = 'mail:write';

    /** The letters about invoices with the finance scope alone (F2), as in REST. */
    protected string $orScope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['job' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the job (start_letters_pdf)')->required(),
        ];
    }
}
