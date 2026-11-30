<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_invoice')]
#[Description('Creates a single invoice as a draft: one payer (a person) or one organisation of the address book (a firm, an organiser, a municipality; see list_organisations), independent of events, with lines of a description and an amount, each booked on an income account (default Other income) and a cost centre (default the standard cost centre of the account, else the standard cost centre). Nothing is sent: show the draft to the human, then issue_invoice.')]
class CreateInvoice extends ApiTool
{
    public const ENDPOINT = ['POST', '/invoices'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'payer' => $schema->string()->description('public id of the person who pays; or organisation instead'),
            'organisation' => $schema->string()->description('id or exact name of the organisation of the address book that pays (instead of payer)'),
            'lines' => $schema->array()->items($schema->object())->description('objects with description (up to 250 characters), amount (in the currency of the installation), revenue_account (id or exact name of an income account, optional) and cost_center (id or exact name, optional)')->required(),
        ];
    }
}
