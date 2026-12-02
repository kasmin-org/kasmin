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

#[Name('get_letters_pdf')]
#[Description('How far a letters PDF in the background is (start_letters_pdf): status running, done, failed or expired (the file is deleted a day after it was finished), block of blocks, letters in the file, letters without an address, when it expires, file_available (the file can be downloaded) and awaits_marking (its letters still wait for mark_letters_pdf_printed – also after the file was deleted).')]
#[IsReadOnly]
class GetLettersPdf extends ApiTool
{
    public const ENDPOINT = ['GET', '/letters/jobs/{job}'];

    protected string $scope = 'mail:read';

    protected string $orScope = 'finance:read';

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
