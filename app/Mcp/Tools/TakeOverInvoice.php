<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('take_over_invoice')]
#[Description('Takes over one invoice that is still open in the system used before (e.g. at the move to Kasmin): it keeps its old number (refused when an invoice has it; an invoice of the archive with the number is replaced), its date and due date, is not sent and books no income – its open amount (total minus paid, what was paid in the old system) is a receivable of the opening. Afterwards it is like any invoice: open in the list and the portal, matched by the bank import by its number, reminded and dunned by its due date; a payment is record_payment. Only invoices with something open: paid ones belong into the invoice archive; an invoice of the archive with the same number is replaced (its PDF kept). The payer: payer (person id), or source and source_id of the people import, or organisation. Show the human the list of invoices before taking them over.')]
class TakeOverInvoice extends ApiTool
{
    public const ENDPOINT = ['POST', '/invoices/opening'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'payer' => $schema->string()->description('public id of the person who pays; or source and source_id, or organisation instead'),
            'source' => $schema->string()->description('the source of the people import the payer came with (together with source_id)'),
            'source_id' => $schema->string()->description('the source_id of the payer in that import, e.g. the id of the person in the old system'),
            'organisation' => $schema->string()->description('id or exact name of the organisation of the address book that pays (instead of payer)'),
            'number' => $schema->string()->description('the old invoice number, exactly as in the old system (at most 60 characters)')->required(),
            'issued_on' => $schema->string()->description('the old invoice date YYYY-MM-DD (not in the future)')->required(),
            'due_on' => $schema->string()->description('the old due date YYYY-MM-DD; default the invoice date plus the payment term of the settings'),
            'paid' => $schema->number()->description('what was paid of it in the old system already (a part payment; default 0); open is the total minus this'),
            'lines' => $schema->array()->items($schema->object())->description('objects with description (up to 250 characters) and amount; optional person (public id of the person the line is for, default the payer; for a membership fee the person with the membership, e.g. the child – without it the one child of the payer with such a membership), membership_type (id or exact name) with year: the membership fee of that year – the fee run does not invoice it again; optional revenue_account and cost_center (what the cash-basis report counts its payment as)')->required(),
        ];
    }
}
