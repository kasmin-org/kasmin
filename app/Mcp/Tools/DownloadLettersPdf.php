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

#[Name('download_letters_pdf')]
#[Description('The finished letters PDF (or labels) of a job of start_letters_pdf, as base64 (at most 8 MB; larger files via REST). It holds names, addresses, letters and invoices, and goes to the provider of the assistant: only when the human asks for the file. An error while it is being made or failed; after a day the file is deleted. Marks nothing.')]
#[IsReadOnly]
class DownloadLettersPdf extends ApiTool
{
    public const ENDPOINT = ['GET', '/letters/jobs/{job}/download'];

    protected string $scope = 'mail:read';

    protected string $orScope = 'finance:read';

    /** The only tool that hands over a file (0.46, decided by the product owner); larger files via REST. */
    protected int $maxFileBytes = 8 * 1048576;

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
