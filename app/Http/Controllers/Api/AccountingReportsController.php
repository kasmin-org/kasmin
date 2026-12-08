<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Period;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\JournalExport;
use App\Support\Accounting\JournalPrint;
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
 * Reports of the accounting (E1), as on the page Accounting → Reports: balance sheet, income statement, income and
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
     * open_items (date), advances (date: the advances open on that day, 0.39), payables (date: the supplier invoices still to pay), fixed_assets (period: the fixed assets with
     * their book values), journal (period; as PDF a long journal comes in parts by date: part, from 1, and the header
     * X-Journal-Parts, 0.45). The date is today and the period the current one unless given. While "Use
     * budgets" is off (0.39) the report budget answers 409 and cost_centers has no columns Budget and Difference.
     */
    public function show(Request $request, string $report): JsonResponse|Response
    {
        $this->scope('finance:read');
        abort_unless(array_key_exists($report, (array) __('accounting.reports.kinds')), 404);
        if ($report === 'budget' && ! Accounting::budgets()) {
            return response()->json(['message' => (string) __('accounting.switch.budgets_switched_off_api')], 409); // "Use budgets" is off (0.39)
        }
        $data = $request->validate([
            'date' => ['sometimes', 'nullable', 'date'], 'period' => ['sometimes', 'nullable'], 'cost_center' => ['sometimes', 'nullable'], 'account' => [$report === 'ledger' ? 'required' : 'sometimes', 'nullable'],
            'from' => ['sometimes', 'nullable', 'date'], 'to' => ['sometimes', 'nullable', 'date'], 'compare' => ['sometimes', 'nullable', 'date'],
            'format' => ['sometimes', 'nullable', Rule::in(['json', ...ListExport::FORMATS])],
            'part' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $table = $this->table($report, $data);
        $format = (string) ($data['format'] ?? 'json');
        if ($format === 'json') {
            return response()->json(['data' => ['report' => $report, 'title' => $table->title, 'headers' => $table->headers, 'rows' => $table->rows, 'confidential' => $table->confidential]]);
        }
        Audit::record('accounting.report_exported', null, null, ['report' => $report, 'format' => $format]);
        $period = $report === 'journal' && $format === 'pdf' ? ($this->findOptional(Period::class, $data['period'] ?? null, 'period') ?? $this->currentPeriod()) : null;
        // A long journal is printed in parts by date (0.45): part (from 1) chooses which, X-Journal-Parts says how many.
        $headers = [];
        if ($period !== null) {
            $parts = app(JournalPrint::class)->parts($period->starts_on, $period->ends_on);
            $part = (int) ($data['part'] ?? 1);
            if ($part > count($parts)) {
                throw ValidationException::withMessages(['part' => [(string) __('statements.journal.no_part', ['parts' => count($parts)])]]);
            }
            $headers = ['X-Journal-Parts' => (string) count($parts)];
            $content = app(JournalPrint::class)->pdf($table->title, $period->starts_on, $period->ends_on, $part);
        } else {
            $content = app(ListExport::class)->render($table, $format);
        }

        return response($content, 200, $headers + [
            'Content-Type' => ListExport::TYPES[$format],
            'Content-Disposition' => ($format === 'pdf' ? 'inline' : 'attachment').'; filename="'.ListExport::fileName(str($table->title)->ascii()->toString(), $format).'"',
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
        $period = fn (): Period => $this->findOptional(Period::class, $data['period'] ?? null, 'period') ?? $this->currentPeriod()
            ?? throw ValidationException::withMessages(['period' => ['There is no period yet.']]);

        return match ($report) {
            'balance' => $reports->balanceSheet($day),
            'income' => $reports->incomeStatement($period(), $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')),
            'cash' => $annual->incomeAndExpenditure($period(), $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')),
            'assets' => $annual->assets($day, isset($data['compare']) ? Carbon::parse($data['compare']) : null),
            // As PDF the journal is printed as text (JournalPrint): the table is not needed, only its title (0.45).
            'journal' => ($data['format'] ?? null) === 'pdf' ? new ListTable($this->journalTitle($period()), [], [], true) : $this->journal($period()),
            'cost_centers' => $reports->costCenters($period()),
            'budget' => $reports->budget($period(), $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')),
            'funds' => $reports->funds($period()),
            'ledger' => $reports->ledger($this->find(Account::class, $data['account'], 'account'),
                Carbon::parse($data['from'] ?? $this->currentPeriod()->starts_on ?? LocalTime::today()->startOfYear()), Carbon::parse($data['to'] ?? LocalTime::today())),
            'payables' => $reports->payables($day),
            'advances' => $reports->advances($day),
            'fixed_assets' => $reports->assets($period()),
            default => $reports->openItems($day),
        };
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
