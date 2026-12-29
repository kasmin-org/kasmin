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

#[Name('get_report')]
#[Description('A report of the accounting as a table (title, headers, rows; amounts as text): balance (balance sheet on date), income (income statement of period, optionally of cost_center), cash (income and expenditure account of period on a cash basis: money in and out by what it was for, optionally of cost_center), assets (statement of assets on date, optionally compared with compare), cost_centers (period), budget (plan, actual and difference per account and cost centre, period, optionally cost_center; only while budgets are used, otherwise HTTP 409 – then cost_centers has no budget columns either), funds (statement of funds, period), ledger (account from to), open_items (what people owe and what is owed to people and suppliers, on date), payables (supplier invoices still to pay on date, earliest due first), fixed_assets (fixed assets of a period with book values at the start and the end, additions, depreciation and disposals) or journal (the bookings of period in pages of 100: page from 1, meta names the last page; every page starts with what the pages before bring forward). Balance, income and fixed_assets only while fixed assets and deferrals (for the balance sheet) are used, cost_centers only with cost centres, funds only with funds – otherwise HTTP 409, as on the page. Date default today, period default the current one.')]
#[IsReadOnly]
class GetReport extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/reports/{report}'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        unset($args['format']); // files (CSV, XLSX, PDF) are not for a tool answer

        return $this->callEndpoint($args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'report' => $schema->string()->description('balance, income, cash, assets, cost_centers, budget, funds, ledger, open_items, payables, fixed_assets or journal')->required(),
            'date' => $schema->string()->description('day (YYYY-MM-DD) for balance, assets, open_items and payables'),
            'compare' => $schema->string()->description('assets: a second day (YYYY-MM-DD) to compare with'),
            'period' => $schema->string()->description('period: id or exact name'),
            'cost_center' => $schema->string()->description('income, cash and budget: only this cost centre, id or exact name'),
            'account' => $schema->string()->description('ledger: the account, id or exact name or account number'),
            'from' => $schema->string()->description('ledger: from date'),
            'to' => $schema->string()->description('ledger: to date'),
            'page' => $schema->integer()->description('journal: the page of 100 bookings, from 1 (default 1)'),
        ];
    }
}
