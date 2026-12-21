<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Period;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\ActivePeriod;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\Chart;
use App\Support\Accounting\JournalExport;
use App\Support\Accounting\JournalPrint;
use App\Support\Accounting\ReportPack;
use App\Support\Accounting\Reports;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Lists\ListExport;
use App\Support\Lists\ListTable;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports of the accounting: balance sheet, income statement, income and expenditure account, statement of assets,
 * cost centres with budget, budget and actual per account, statement of funds, ledger of an account, open items,
 * open supplier invoices, the fixed assets and the journal – shown and exported as Excel, CSV or PDF.
 */
class AccountingReportsPage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $slug = 'accounting/reports';

    protected string $view = 'filament.accounting.reports';

    /** Rows of a report shown on the page at most (0.45); the exports have all of them. The journal is shown in pages instead. */
    public const SCREEN_ROWS = 1000;

    /** The income and expenditure account first: what an association without a balance sheet reports. */
    public string $report = 'cash';

    public ?int $period = null;

    public ?int $costCenter = null;

    public ?int $account = null;

    public ?string $day = null;

    /** Statement of assets: a second day to compare with (empty: none). */
    public ?string $compare = null;

    public ?string $from = null;

    public ?string $to = null;

    /** The part of a long journal for its PDF (0.45, JournalPrint::parts()), from 1. */
    public int $part = 1;

    /** The page of the journal on the screen, from 1 (AnnualReports::$bookingsPerPage bookings each); the exports have all of them. */
    public int $journalPage = 1;

    public static function getNavigationLabel(): string
    {
        return __('accounting.reports.title');
    }

    public function getTitle(): string
    {
        return __('accounting.reports.title');
    }

    public static function canAccess(): bool
    {
        return Accounting::used() && Permissions::current('finance');
    }

    public function mount(): void
    {
        $this->report = (string) request()->query('report', 'cash');
        if (! array_key_exists($this->report, $this->reports())) {
            $this->report = 'cash'; // a link to a report that is switched off, e.g. the budget while "Use budgets" is off
        }
        $this->account = request()->integer('account') ?: null;
        // The booking period chosen at the top of the menu; up to today while it runs, else (a period in the past, or
        // one that has not begun yet: it ended before it began) up to its last day.
        $current = ActivePeriod::get();
        $this->period = $current?->id;
        $today = LocalTime::today()->toDateString();
        $last = $current === null || ($current->starts_on->toDateString() <= $today && $today <= $current->ends_on->toDateString())
            ? $today : $current->ends_on->toDateString();
        $this->day = $last;
        $this->from = $current?->starts_on->toDateString() ?? LocalTime::today()->startOfYear()->toDateString();
        $this->to = $last;
        // A click on an account of the chart opens its ledger for the period shown there.
        foreach (['from', 'to'] as $key) {
            $value = request()->query($key);
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                $this->{$key} = $value;
            }
        }
    }

    /** @return array<string, string> */
    public function reports(): array
    {
        $all = __('accounting.reports.kinds');

        return array_filter($all, fn (string $key) => match ($key) {
            'cost_centers' => Accounting::costCenters(),
            // Balance sheet and income statement count open invoices and show another result than the income and
            // expenditure account; only an association that keeps a balance sheet needs them.
            'balance', 'income', 'fixed_assets' => Accounting::balanceSheet(),
            'budget' => Accounting::budgets(), // 0.39: "Use budgets"
            'funds' => Accounting::funds(),
            default => true,
        }, ARRAY_FILTER_USE_KEY);
    }

    /** Another period or report starts at the first page of the journal. */
    public function updatedPeriod(): void
    {
        $this->journalPage = 1;
    }

    public function updatedReport(): void
    {
        $this->journalPage = 1;
    }

    /** How many pages the journal has on the screen; 1 for every other report. */
    public function journalPages(): int
    {
        $period = $this->report === 'journal' ? Period::query()->find($this->period) : null;

        return $period !== null ? app(AnnualReports::class)->journalPages($period->starts_on, $period->ends_on) : 1;
    }

    /**
     * The report chosen. $journalPage: only this page of the journal (the screen: a year at once was a megabyte of HTML);
     * without it the whole journal, for the exports.
     */
    public function table(?int $journalPage = null): ?ListTable
    {
        $reports = app(Reports::class);
        $annual = app(AnnualReports::class);
        $period = Period::query()->find($this->period);
        if (! array_key_exists($this->report, $this->reports())) {
            return null; // switched off meanwhile, or a name typed into the request
        }

        return match ($this->report) {
            'balance' => $reports->balanceSheet(Carbon::parse($this->day ?? LocalTime::today())),
            'income' => $period !== null ? $reports->incomeStatement($period, CostCenter::query()->find($this->costCenter)) : null,
            'cash' => $period !== null ? $annual->incomeAndExpenditure($period, CostCenter::query()->find($this->costCenter)) : null,
            'assets' => $annual->assets(Carbon::parse($this->day ?? LocalTime::today()), filled($this->compare) ? Carbon::parse((string) $this->compare) : null),
            'journal' => $period !== null ? $annual->journal($period->starts_on, $period->ends_on, (string) __('statements.journal.of_period', ['period' => $period->name]), $journalPage) : null,
            'cost_centers' => $period !== null ? $reports->costCenters($period) : null,
            'budget' => $period !== null ? $reports->budget($period, Accounting::costCenters() ? CostCenter::query()->find($this->costCenter) : null) : null,
            'funds' => $period !== null ? $reports->funds($period) : null,
            'ledger' => ($account = Account::query()->find($this->account)) !== null ? $reports->ledger($account, Carbon::parse($this->from ?? LocalTime::today()), Carbon::parse($this->to ?? LocalTime::today())) : null,
            'open_items' => $reports->openItems(Carbon::parse($this->day ?? LocalTime::today())),
            'payables' => $reports->payables(Carbon::parse($this->day ?? LocalTime::today())),
            'fixed_assets' => $period !== null ? $reports->assets($period) : null,
            default => null,
        };
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        $periods = fn () => Period::query()->latest('starts_on')->pluck('name', 'id')->all();

        return [
            Action::make('pack')->label(__('statements.pack.action'))->icon('heroicon-o-document-text')->color('gray')
                ->visible(fn () => Period::query()->exists())
                ->modalHeading(__('statements.pack.heading'))->modalDescription(__('statements.pack.hint'))->modalSubmitActionLabel(__('statements.pack.action'))
                ->schema([Select::make('period')->label(__('accounting.period'))->options($periods)->default(fn () => $this->period)->required()])
                ->action(function (array $data): StreamedResponse {
                    $period = Period::query()->findOrFail((int) $data['period']);
                    $content = app(ReportPack::class)->pdf($period);

                    return response()->streamDownload(fn () => print ($content), ReportPack::fileName($period), ['Content-Type' => 'application/pdf']);
                }),
            Action::make('tax_export')->label(__('statements.export.action'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => Period::query()->exists())
                ->modalHeading(__('statements.export.heading'))->modalDescription(__('statements.export.hint'))->modalSubmitActionLabel('CSV')
                ->schema([
                    Select::make('period')->label(__('accounting.period'))->options($periods)->default(fn () => $this->period)->required()->live(),
                    Radio::make('layout')->label(__('statements.export.layout'))->options(__('statements.export.layouts'))->default('kasmin')->required(),
                    Checkbox::make('names')->label(__('statements.export.names'))->helperText(__('statements.export.names_hint'))->default(false),
                    Text::make(function ($get) {
                        $period = Period::query()->find((int) $get('period'));
                        $missing = $period !== null ? app(JournalExport::class)->withoutNumber($period->starts_on, $period->ends_on) : 0;

                        // While "Use account numbers" is off, the field Number is hidden – say where to switch it on.
                        return $missing > 0 ? __(Chart::numbers() ? 'statements.export.no_number' : 'statements.export.no_number_switch', ['count' => $missing]) : '';
                    }),
                ])
                ->action(function (array $data): StreamedResponse {
                    $period = Period::query()->findOrFail((int) $data['period']);
                    $layout = in_array($data['layout'] ?? null, JournalExport::LAYOUTS, true) ? (string) $data['layout'] : 'kasmin';
                    $content = app(JournalExport::class)->csv($period->starts_on, $period->ends_on, $layout, (bool) ($data['names'] ?? false));

                    return response()->streamDownload(fn () => print ($content), JournalExport::fileName($period->starts_on, $period->ends_on, $layout),
                        ['Content-Type' => $layout === 'bmd_datev' ? 'text/csv; charset=Windows-1252' : 'text/csv; charset=UTF-8']);
                }),
        ];
    }

    public function export(string $format): ?StreamedResponse
    {
        $table = $this->table();
        if ($table === null || ! in_array($format, ListExport::FORMATS, true)) {
            return null;
        }
        Audit::record('accounting.report_exported', null, null, ['report' => $this->report, 'format' => $format]);
        $period = Period::query()->find($this->period);
        $content = $this->report === 'journal' && $format === 'pdf' && $period !== null
            ? app(JournalPrint::class)->pdf($table->title, $period->starts_on, $period->ends_on, max(1, min($this->part, count($this->journalParts())))) // a year as a table is too big for a PDF
            : app(ListExport::class)->render($table, $format);

        return response()->streamDownload(fn () => print ($content), ListExport::fileName($table->title, $format), ['Content-Type' => ListExport::TYPES[$format]]);
    }

    /**
     * The parts of the PDF of a long journal (0.45): part => "Part 2: 01/04/2026 – 30/06/2026"; one part for a journal that fits
     * into one PDF.
     *
     * @return array<int, string>
     */
    public function journalParts(): array
    {
        $period = $this->report === 'journal' ? Period::query()->find($this->period) : null;
        if ($period === null) {
            return [1 => ''];
        }
        $parts = [];
        foreach (app(JournalPrint::class)->parts($period->starts_on, $period->ends_on) as $i => $range) {
            $parts[$i + 1] = (string) __('statements.journal.part_label', ['part' => $i + 1, 'from' => $range['from']->isoFormat('L'), 'to' => $range['to']->isoFormat('L')]);
        }

        return $parts;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $pages = $this->journalPages();
        $this->journalPage = max(1, min($this->journalPage, $pages)); // bookings were reversed meanwhile, or a number typed into the request

        return [
            'journalParts' => $this->journalParts(),
            'journalPages' => $pages,
            'table' => $this->table($this->journalPage),
            'periods' => Period::query()->latest('starts_on')->pluck('name', 'id')->all(),
            'centers' => Accounting::costCenters() ? CostCenter::query()->orderBy('name')->pluck('name', 'id')->all() : [],
            'accounts' => Account::query()->orderBy('sort')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all(),
        ];
    }
}
