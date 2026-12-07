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

#[Name('list_bookings')]
#[Description('Lists the bookings, newest first, with number, date, text, receipt number, kind, total, origin (where it comes from) with the document behind it (source: type and id), the accounts on the debit and on the credit side, and their lines (account, debit, credit, cost centre, fund, event). Filter by date, period, account, cost centre, event, kind, origin and text. In pages.')]
#[IsReadOnly]
class ListBookings extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/bookings'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('from date (YYYY-MM-DD)'),
            'to' => $schema->string()->description('to date (YYYY-MM-DD)'),
            'period' => $schema->string()->description('period: id or exact name'),
            'account' => $schema->string()->description('bookings with a line on this account: id or exact name or account number'),
            'cost_center' => $schema->string()->description('bookings with a line on this cost centre: id or exact name'),
            'event' => $schema->string()->description('bookings with a line for this event: its public id'),
            'kind' => $schema->string()->description('manual, invoice, credit_note, payment, refund, expense, expense_payout, allocation, closing, fund_transfer, opening …'),
            'origin' => $schema->string()->description('where the bookings come from: manual (typed in), invoice, payment, refund, expense, advance, supplier_invoice, bank, asset, deferral, opening, closing'),
            'search' => $schema->string()->description('text or receipt number contains'),
            'page' => $schema->integer()->description('page number'),
        ];
    }
}
