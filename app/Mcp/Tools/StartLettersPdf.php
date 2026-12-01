<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('start_letters_pdf')]
#[Description('Starts the PDF of letters of the print queue ("To print") in the background: kind letters (default; every letter for a window envelope with its invoices) or labels (address labels of the letters, needs people:read as well). The letters are printed in blocks of 40 within the time limit of a request and joined into one file. Answers the job (id, status running or done, block of blocks); call continue_letters_pdf while it is running – the cron job also goes on by itself. The file itself is not given over MCP: when it is done, the human downloads it on the page "To print" (or a script via REST GET /letters/jobs/{id}/download). The same letters while a job runs give that job. Marks nothing: printed_ids are the letters in the file.')]
class StartLettersPdf extends ApiTool
{
    public const ENDPOINT = ['POST', '/letters/jobs'];

    protected string $scope = 'mail:read';

    /** The letters about invoices with the finance scope alone (F2), as in REST. */
    protected string $orScope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['letters', 'labels'])->description('letters (default) or labels'),
            'ids' => $schema->array()->items($schema->integer())->description('ids of the letters (list_letters); default: all waiting'),
            'layout' => $schema->string()->enum(['3x8', '3x7', '2x8', '2x7'])->description('labels: the sheet (default 3x8)'),
            'start' => $schema->integer()->description('labels: the first free label of a sheet used in part (default 1)'),
        ];
    }
}
