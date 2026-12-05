<?php

namespace App\Support\Accounting;

use App\Models\Budget;
use App\Models\FixedAsset;
use App\Models\Period;
use App\Models\Person;
use App\Models\SupplierInvoice;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Install\Requirements;
use App\Support\Lists\ListTable;
use App\Support\LocalTime;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/**
 * The report pack of a period for the audit (Rechnungsprüfung): one PDF with a cover page – organisation, period, its
 * status, when and by whom the pack was made, key figures and the checks of the statements – and every report of the
 * period: income and expenditure account, statement of assets (start and end), balance sheet, income statement, cost
 * centres (when switched on), the budget (when budgets are used and the period has one), the statement of funds (when switched on), the fixed
 * assets (when there are any), the open items, the advances open on the last day (when there are any), the open supplier invoices (when there are any) and the journal. Every
 * pack is recorded in the audit log.
 *
 * @phpstan-type Pack array{period: Period, organisation: string, created_at: Carbon, created_by: string, status: string, reopened: string|null, figures: array<string, int>, checks: array<string, int>, tables: array<string, ListTable>}
 */
class ReportPack
{
    public function __construct(private readonly Reports $reports, private readonly AnnualReports $annual) {}

    /**
     * The pack; without $journal its journal is an empty table with the title only (the PDF prints the journal as text,
     * JournalPrint: building the table of 10,000 bookings as well would cost seconds and memory for nothing).
     *
     * @return Pack
     */
    public function build(Period $period, bool $journal = true): array
    {
        $start = $period->starts_on->copy();
        $end = $period->ends_on->copy();
        $tables = [
            'cash' => $this->annual->incomeAndExpenditure($period),
            'assets' => $this->annual->assets($end, $start->copy()->subDay()),
            'balance' => $this->reports->balanceSheet($end),
            'income' => $this->reports->incomeStatement($period),
        ];
        if (Accounting::costCenters()) {
            $tables['cost_centers'] = $this->reports->costCenters($period);
        }
        if (Accounting::budgets() && Budget::query()->where('period_id', $period->id)->exists()) {
            $tables['budget'] = $this->reports->budget($period);
        }
        if (Accounting::funds()) {
            $tables['funds'] = $this->reports->funds($period);
        }
        if (FixedAsset::query()->whereDate('acquired_on', '<=', $end->toDateString())->exists()) {
            $tables['fixed_assets'] = $this->reports->assets($period);
        }
        $tables['open_items'] = $this->reports->openItems($end);
        $advances = $this->reports->advances($end);
        if (count($advances->rows) > 1) { // more than the total: advances open on the last day (0.39)
            $tables['advances'] = $advances;
        }
        if (SupplierInvoice::query()->whereDate('issued_on', '<=', $end->toDateString())->exists()) {
            $tables['payables'] = $this->reports->payables($end);
        }
        $title = (string) __('statements.journal.of_period', ['period' => $period->name]);
        $tables['journal'] = $journal ? $this->annual->journal($start, $end, $title) : new ListTable($title, [], [], true);
        $figures = $this->annual->figures($period);
        $closedBy = Person::query()->find($period->closed_by_id)?->fullName();

        return [
            'period' => $period, 'organisation' => (string) Settings::get('organisation_name'), 'created_at' => LocalTime::now(), 'created_by' => self::creator(),
            'status' => $period->isClosed()
                ? ($closedBy !== null ? (string) __('statements.pack.closed', ['date' => $period->closed_at?->isoFormat('LLL'), 'name' => $closedBy]) : (string) __('statements.pack.closed_unknown', ['date' => $period->closed_at?->isoFormat('LLL')]))
                : (string) __('statements.pack.open'),
            'reopened' => $period->reopened_reason,
            'figures' => [
                'income' => $figures['income'], 'expense' => $figures['expense'], 'surplus' => $figures['surplus'], 'result' => $figures['result'],
                'money_start' => $figures['money_start'], 'money_end' => $figures['money_end'], 'net' => $figures['net'], 'bookings' => $figures['bookings'],
            ],
            'checks' => [
                'cash' => $figures['money_start'] + $figures['surplus'] + $figures['other'] - $figures['money_end'],
                'assets' => $figures['net'] - $figures['equity'],
                'journal' => $figures['debit'] - $figures['credit'],
            ],
            'tables' => $tables,
        ];
    }

    /**
     * The PDF of the pack; making it is recorded in the audit log. A journal too long for one PDF (JournalPrint::parts(),
     * 0.45) is not in the pack: the pack lists its parts, which are printed one by one as the report "Journal".
     */
    public function pdf(Period $period): string
    {
        Requirements::moreMemory(); // the journal grows with the year
        $pack = $this->build($period, journal: false);
        self::record($period, 'pdf');

        $print = app(JournalPrint::class);
        $parts = $print->parts($period->starts_on->copy(), $period->ends_on->copy());
        $journal = count($parts) === 1 ? $print->lines($period->starts_on->copy(), $period->ends_on->copy()) : null;
        $partLabels = array_map(fn (array $range, int $i) => (string) __('statements.journal.part_label', ['part' => $i + 1, 'from' => $range['from']->isoFormat('L'), 'to' => $range['to']->isoFormat('L')]), $parts, array_keys($parts));

        return JournalPrint::numbered(Pdf::loadView('pdf.report-pack', ['pack' => $pack, 'journal' => $journal, 'journalParts' => $partLabels])->setPaper('a4'));
    }

    public static function record(Period $period, string $format): void
    {
        Audit::record('accounting.report_pack_created', $period, null, ['period' => $period->name, 'format' => $format]);
    }

    public static function fileName(Period $period): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9_.-]+/', '-', str((string) __('statements.pack.title', ['period' => $period->name]))->ascii()->toString()), '-').'.pdf';
    }

    /** Who makes the pack: the person logged in, or the API token and the person it acts for. */
    public static function creator(): string
    {
        $user = auth()->user();
        $person = $user instanceof Person ? $user->fullName() : '–';
        $token = ApiContext::token();

        return $token !== null ? (string) __('statements.pack.token', ['name' => $token->name, 'person' => $person]) : $person;
    }
}
