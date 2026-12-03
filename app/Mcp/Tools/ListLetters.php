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

#[Name('list_letters')]
#[Description('The letters for people and organisations who get their mails by post ("To print"): status print (waiting, the default), printed, held (with a mailing not sent yet) or all; each with kind, subject, recipient, the address it is printed with now (null: none, it is left out of the PDF), its enclosures and when it was printed. meta.waiting is the number still to print. The PDF: download_letters_part (up to 40 letters) or start_letters_pdf.')]
#[IsReadOnly]
class ListLetters extends ApiTool
{
    public const ENDPOINT = ['GET', '/letters'];

    protected string $scope = 'mail:read';

    /** The letters about invoices with the finance scope alone (F2, 0.37), as in REST. */
    protected string $orScope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['print', 'printed', 'held', 'all'])->description('which letters; default print (waiting)'),
            'page' => $schema->integer()->description('page number'),
        ];
    }
}
