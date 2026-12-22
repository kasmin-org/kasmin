<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Period;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\JournalExport;
use App\Support\Accounting\ReportPack;
use App\Support\Accounting\Reports;
use App\Support\Api\AccountingPresenter;
use App\Support\Audit\Audit;
use App\Support\Lists\ListExport;
use App\Support\Lists\ListTable;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports of the accounting, as on the page Accounting → Reports: balance sheet, income statement, income and
 * expenditure account, statement of assets, cost centres, budget and actual per account, statement of funds, ledger of
 * an account, open items, open supplier invoices, the fixed assets and the journal. Scope: finance:read.
 */
class AccountingReportsController extends AccountingController
{
    /**
     * One report as a table (title, headers, rows; amounts as text in the currency of the installation), or with
     * format csv, xlsx or pdf as the file of Export on the page (logged). report: balance (date), income (period,
     * cost_center), cash – the income and expenditure account (period, cost_center), assets – the statement of assets
     * (date, compare), cost_centers (period), budget (period, cost_center), funds (period), ledger (account, from, to),
     * open_items (date), payables (date: the supplier invoices still to pay), fixed_assets (period: the fixed assets with
     * their book values), journal (period; as json, csv or xlsx – a year of bookings is too big for a PDF; as json in pages of 100
     * bookings, page from 1, each with what it brings forward and carries forward, as on the page; meta names page and last_page;
     * csv and xlsx have all of them). The date is today and the period the current one unless given. As on the page, a report of a
     * part that is switched off answers 409 with the switch: balance, income and fixed_assets without "Fixed assets and deferrals
     * (for the balance sheet)", budget without "Use budgets", cost_centers without cost centres, funds without funds; while
     * budgets are off cost_centers has no columns Budget and Difference.
     */
    public function show(Request $request, string $report): JsonResponse|Response
    {
        $this->scope('finance:read');
        abort_unless(array_key_exists($report, (array) __('accounting.reports.kinds')), 404);
        if (($off = Reports::switchedOff($report)) !== null) {
            return response()->json(['message' => $off], 409);
        }
        $data = $request->validate([
            'date' => ['sometimes', 'nullable', 'date'], 'period' => ['sometimes', 'nullable'], 'cost_center' => ['sometimes', 'nullable'], 'account' => [$report === 'ledger' ? 'required' : 'sometimes', 'nullable'],
            'from' => ['sometimes', 'nullable', 'date'], 'to' => ['sometimes', 'nullable', 'date'], 'compare' => ['sometimes', 'nullable', 'date'],
            'format' => ['sometimes', 'nullable', Rule::in($report === 'journal' ? ['json', 'xlsx', 'csv'] : ['json', ...ListExport::FORMATS])],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ], $report === 'journal' ? ['format.in' => (string) __('statements.journal.no_pdf')] : []);
        $format = (string) ($data['format'] ?? 'json');
        if ($report === 'journal' && $format === 'json') {
            // As on the page: in pages, with what the pages before bring forward; a page after the last one is the last one.
            $period = $this->reportPeriod($data);
            $pages = app(AnnualReports::class)->journalPages($period->starts_on, $period->ends_on);
            $page = min(max(1, $request->integer('page', 1)), $pages);
            $table = app(AnnualReports::class)->journal($period->starts_on, $period->ends_on, $this->journalTitle($period), $page);

            return response()->json(['data' => ['report' => $report, 'title' => $table->title, 'headers' => $table->headers, 'rows' => $table->rows, 'confidential' => $table->confidential],
                'meta' => ['page' => $page, 'last_page' => $pages]]);
        }
        $table = $this->table($report, $data);
        if ($format === 'json') {
            return response()->json(['data' => ['report' => $report, 'title' => $table->title, 'headers' => $table->headers, 'rows' => $table->rows, 'confidential' => $table->confidential]]);
        }
        Audit::record('accounting.report_exported', null, null, ['report' => $report, 'format' => $format]);
        $content = app(ListExport::class)->render($table, $format);

        return response($content, 200, [
            'Content-Type' => ListExport::TYPES[$format],
            'Content-Disposition' => ($format === 'pdf' ? 'inline' : 'attachment').'; filename="'.ListExport::fileName($table->title, $format).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The report pack of a period for the audit (period, default the current one): with format pdf the PDF of
     * Accounting → Reports → Report pack, otherwise its content as JSON – cover (period, status, created at and by,
     * key figures, checks) and every report as a table. Every pack is logged.
     */
    public function pack(Request $request): JsonResponse|Response
    {
        $this->scope('finance:read');
        $data = $request->validate(['period' => ['sometimes', 'nullable'], 'format' => ['sometimes', 'nullable', Rule::in(['json', 'pdf'])]]);
        $period = $this->findOptional(Period::class, $data['period'] ?? null, 'period') ?? $this->currentPeriod()
            ?? throw ValidationException::withMessages(['period' => ['There is no period yet.']]);
        if (($data['format'] ?? 'json') === 'pdf') {
            return response(app(ReportPack::class)->pdf($period), 200, [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.ReportPack::fileName($period).'"',
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            ]);
        }
        $pack = app(ReportPack::class)->build($period);
        ReportPack::record($period, 'json');

        return response()->json(['data' => [
            'period' => AccountingPresenter::period($period), 'organisation' => $pack['organisation'], 'status' => $pack['status'],
            'created_at' => $pack['created_at']->toIso8601String(), 'created_by' => $pack['created_by'],
            'figures' => collect($pack['figures'])->map(fn (int $v, string $key) => $key === 'bookings' ? $v : AccountingPresenter::amount($v))->all(),
            'checks' => array_map(AccountingPresenter::amount(...), $pack['checks']),
            'reports' => array_map(fn (string $key, ListTable $t) => ['report' => $key, 'title' => $t->title, 'headers' => $t->headers, 'rows' => $t->rows, 'confidential' => $t->confidential],
                array_keys($pack['tables']), $pack['tables']),
        ]]);
    }

    /**
     * The journal for the tax adviser: period (default the current one) or from and to, layout kasmin (one row per line,
     * every column) or bmd_datev (account and counter account, close to the imports of BMD and DATEV), names (true: the
     * names of persons and the notes of the lines; else the public id). As the CSV file of the admin interface, or with
     * format json as headers and rows. Every export is logged.
     */
    public function export(Request $request): JsonResponse|Response
    {
        $this->scope('finance:read');
        $data = $request->validate([
            'period' => ['sometimes', 'nullable'], 'from' => ['nullable', 'date', 'required_with:to'], 'to' => ['nullable', 'date', 'required_with:from', 'after_or_equal:from'],
            'layout' => ['sometimes', 'nullable', Rule::in(JournalExport::LAYOUTS)], 'names' => ['sometimes', 'boolean'], 'format' => ['sometimes', 'nullable', Rule::in(['csv', 'json'])],
        ]);
        if (isset($data['from'], $data['to'])) {
            [$from, $to] = [Carbon::parse($data['from']), Carbon::parse($data['to'])];
        } else {
            $period = $this->findOptional(Period::class, $data['period'] ?? null, 'period') ?? $this->currentPeriod()
                ?? throw ValidationException::withMessages(['period' => ['There is no period yet.']]);
            [$from, $to] = [$period->starts_on, $period->ends_on];
        }
        $layout = (string) ($data['layout'] ?? 'kasmin');
        $names = (bool) ($data['names'] ?? false);
        $export = app(JournalExport::class);
        if (($data['format'] ?? 'csv') === 'json') {
            $table = $export->table($from, $to, $layout, $names);
            JournalExport::record($from, $to, $layout, $names, count($table['rows']), 'json');

            return response()->json(['data' => ['layout' => $layout, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'names' => $names] + $table]);
        }

        return response($export->csv($from, $to, $layout, $names), 200, [
            'Content-Type' => $layout === 'bmd_datev' ? 'text/csv; charset=Windows-1252' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.JournalExport::fileName($from, $to, $layout).'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function table(string $report, array $data): ListTable
    {
        $reports = app(Reports::class);
        $annual = app(AnnualReports::class);
        $day = Carbon::parse($data['date'] ?? LocalTime::today());
        $period = fn (): Period => $this->reportPeriod($data);

        return match ($report) {
            'balance' => $reports->balanceSheet($day),
            'income' => $reports->incomeStatement($period(), $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')),
            'cash' => $annual->incomeAndExpenditure($period(), $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')),
            'assets' => $annual->assets($day, isset($data['compare']) ? Carbon::parse($data['compare']) : null),
            'journal' => $this->journal($period()),
            'cost_centers' => $reports->costCenters($period()),
            'budget' => $reports->budget($period(), $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')),
            'funds' => $reports->funds($period()),
            'ledger' => $reports->ledger($this->find(Account::class, $data['account'], 'account'),
                Carbon::parse($data['from'] ?? $this->currentPeriod()->starts_on ?? LocalTime::today()->startOfYear()), Carbon::parse($data['to'] ?? LocalTime::today())),
            'payables' => $reports->payables($day),
            'fixed_assets' => $reports->assets($period()),
            default => $reports->openItems($day),
        };
    }

    /**
     * The period given, else the current one.
     *
     * @param  array<mixed>  $data
     */
    private function reportPeriod(array $data): Period
    {
        return $this->findOptional(Period::class, $data['period'] ?? null, 'period') ?? $this->currentPeriod()
            ?? throw ValidationException::withMessages(['period' => ['There is no period yet.']]);
    }

    private function journal(Period $period): ListTable
    {
        return app(AnnualReports::class)->journal($period->starts_on, $period->ends_on, $this->journalTitle($period));
    }

    private function journalTitle(Period $period): string
    {
        return (string) __('statements.journal.of_period', ['period' => $period->name]);
    }
}
