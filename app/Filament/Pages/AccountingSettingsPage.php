<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Support\InArea;
use App\Filament\Support\SettingsPage;
use App\Filament\Support\Switches\InstantSwitch;
use App\Models\CostCenter;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Chart;
use App\Support\Accounting\CostCenterSwitch;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Money;
use App\Support\Accounting\Retention;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/**
 * Settings of the accounting (R7, R34, R38, 0.33) for the finance roles (Finance – edit): "Use accounting" and below it,
 * since N5, "Use cost centres", "Use funds" and "Use budgets" (before in the global settings), the account numbers, the
 * four-eyes principle of expense claims and the retention of receipt files and IBAN copies. Every switch takes effect at
 * once (N5); the retention periods are switches with a value (a dialog with the period).
 */
class AccountingSettingsPage extends SettingsPage
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $slug = 'settings/accounting';

    public static function getNavigationLabel(): string
    {
        return __('accounting.settings.page');
    }

    public function getTitle(): string
    {
        return __('accounting.settings.page');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && Permissions::allows($person, 'finance', 'edit');
    }

    protected static function keys(): array
    {
        return [];
    }

    protected static function section(): string
    {
        return 'accounting';
    }

    protected function instantSwitches(): array
    {
        $used = fn () => Accounting::used();
        $invalid = fn () => new RuntimeException((string) __('switches.retention.invalid'));

        return [
            // 0.33: off = only invoicing; switched off only while nothing is booked (and no claim or supplier invoice is open).
            'use_accounting' => InstantSwitch::make('use_accounting', $used, fn (bool $on) => Accounting::set($on, 'accounting'))
                ->confirm(fn (bool $on) => __($on ? 'switches.accounting.on' : 'switches.accounting.off'))->reloads(),
            // Moved here from the global settings (N5). Switched on with the set-up dialog of 0.42 (Q38).
            'use_cost_centers' => InstantSwitch::make('use_cost_centers', fn () => Accounting::costCenters(), fn (bool $on) => Accounting::setCostCenters($on, 'accounting'))
                ->onAction(fn () => 'switchOnCostCenters')->confirm(fn (bool $on) => $on ? null : __('switches.cost_centers.off'))
                ->allowed($used)->reloads(),
            'use_funds' => InstantSwitch::make('use_funds', fn () => Accounting::funds(), fn (bool $on) => Accounting::setFunds($on, 'accounting'))
                ->allowed(fn () => Accounting::used() && Accounting::costCenters())->reloads(),
            // 0.39 (Q3b): off, nothing of the budgets is shown; stored budgets stay and are there again when switched on.
            Accounting::BUDGETS => InstantSwitch::make(Accounting::BUDGETS, fn () => Accounting::budgets(), fn (bool $on) => Accounting::setBudgets($on, 'accounting'))
                ->allowed($used)->reloads(),
            // N11: expense claims, and what only a balance sheet needs; off only while nothing is open.
            Accounting::EXPENSES => InstantSwitch::make(Accounting::EXPENSES, fn () => Accounting::expenses(), fn (bool $on) => Accounting::setExpenses($on, 'accounting'))
                ->allowed($used)->reloads(),
            Accounting::BALANCE_SHEET => InstantSwitch::make(Accounting::BALANCE_SHEET, fn () => Accounting::balanceSheet(), fn (bool $on) => Accounting::setBalanceSheet($on, 'accounting'))
                ->confirm(fn (bool $on) => $on ? __('switches.balance_sheet.on') : null)->allowed($used)->reloads(),
            // Package 19: account numbers only for those who need them (the export for accounting software).
            Chart::NUMBERS => InstantSwitch::make(Chart::NUMBERS, fn () => Chart::numbers(), fn (bool $on) => Chart::setNumbers($on, 'accounting'))->allowed($used),
            // R34: on only with two people who can approve; off lets one person approve alone – asked first.
            FourEyes::SETTING => InstantSwitch::make(FourEyes::SETTING, fn () => FourEyes::on(), function (bool $on): void {
                if ($on && ! FourEyes::on() && ($why = FourEyes::whyNot()) !== null) {
                    throw new RuntimeException($why);
                }
                FourEyes::set($on, 'accounting');
            })->confirm(fn (bool $on) => $on ? null : __('switches.four_eyes.off'))->allowed(fn () => Accounting::expenses()),
            // R38, N5: switches with a value – the period in a dialog; a change that lets the nightly run delete more needs the typed sentence.
            'retention_receipts' => InstantSwitch::make('retention_receipts', fn () => Retention::receiptYears() !== null,
                fn (bool $on, array $values) => $this->storeRetention($on ? (self::period($values[Retention::RECEIPT_YEARS] ?? null, 1) ?? throw $invalid()) : null, Retention::ibanDays(), $values))
                ->values(
                    fn () => $this->retentionFields(Retention::RECEIPT_YEARS, __('accounting.retention.receipt_years'), __('accounting.retention.receipt_years_hint'), 1, 30),
                    fn () => [Retention::RECEIPT_YEARS => Retention::receiptYears() ?? 7, 'retention_confirmation' => null],
                    fn () => ($years = Retention::receiptYears()) !== null ? trans_choice('switches.retention.after_years', $years, ['count' => $years]) : null,
                    __('switches.retention.receipts_off'),
                )->allowed($used),
            'retention_ibans' => InstantSwitch::make('retention_ibans', fn () => Retention::ibanDays() !== null,
                fn (bool $on, array $values) => $this->storeRetention(Retention::receiptYears(), $on ? (self::period($values[Retention::IBAN_DAYS] ?? null, 0) ?? throw $invalid()) : null, $values))
                ->values(
                    fn () => $this->retentionFields(Retention::IBAN_DAYS, __('accounting.retention.iban_days_latest'), __('accounting.retention.iban_days_latest_hint'), 0, 3650),
                    fn () => [Retention::IBAN_DAYS => Retention::ibanDays() ?? Retention::IBAN_DEFAULT_DAYS, 'retention_confirmation' => null],
                    fn () => ($days = Retention::ibanDays()) !== null ? trans_choice('switches.retention.after_days', $days, ['count' => $days]) : null,
                    __('switches.retention.ibans_off'),
                )->allowed($used),
        ];
    }

    protected function sections(): array
    {
        $used = fn () => Accounting::used();

        return [
            $this->switchesSection([
                Toggle::make('use_accounting')->label(__('accounting.switch.use'))->helperText(__('accounting.switch.use_hint')),
                // N5: the switches of the accounting in one place, below "Use accounting" and only while it is on.
                Toggle::make('use_cost_centers')->label(__('accounting.switch.cost_centers'))->visible($used)
                    ->helperText(fn () => Accounting::costCenters() ? __('accounting.switch.cost_centers_hint') : __('accounting.switch.cost_centers_on_hint')),
                Toggle::make('use_funds')->label(__('accounting.switch.funds'))->helperText(__('accounting.switch.funds_hint'))->visible($used),
                Toggle::make(Accounting::BUDGETS)->label(__('accounting.switch.budgets'))->helperText(__('accounting.switch.budgets_hint'))->visible($used),
                Toggle::make(Accounting::EXPENSES)->label(__('accounting.switch.expenses'))->helperText(__('accounting.switch.expenses_hint'))->visible($used),
                Toggle::make(Accounting::BALANCE_SHEET)->label(__('accounting.switch.balance_sheet'))->helperText(__('accounting.switch.balance_sheet_hint'))->visible($used),
            ], __('accounting.switch.use_section'), __('accounting.switch.use_intro').' '.__('switches.section_hint'), 'accounting'),
            $this->switchesSection([
                Toggle::make(Chart::NUMBERS)->label(__('chart.numbers.use'))->helperText(__('chart.numbers.hint')),
            ], __('chart.numbers.section'), null, 'numbers')->visible($used),
            $this->switchesSection([
                Toggle::make(FourEyes::SETTING)->label(__('accounting.expenses.settings.four_eyes'))
                    ->hintIcon('heroicon-m-question-mark-circle', __('accounting.expenses.settings.four_eyes_hint'))
                    ->helperText(function () {
                        $approvers = FourEyes::approvers();

                        return trans_choice('accounting.four_eyes.approvers', $approvers->count(), ['count' => $approvers->count(),
                            'names' => $approvers->map(fn (Person $person) => $person->fullName())->implode(', ')]);
                    }),
            ], __('accounting.expenses.settings.section'), null, 'four-eyes')->visible(fn () => Accounting::expenses()),
            $this->switchesSection([
                Toggle::make('retention_receipts')->label(__('accounting.retention.receipts'))->helperText(__('accounting.retention.receipts_hint')),
                Toggle::make('retention_ibans')->label(__('accounting.retention.ibans'))->helperText(__('accounting.retention.ibans_hint')),
            ], __('accounting.retention.section'), fn () => __('accounting.retention.intro').' '.__('accounting.retention.current', ['what' => $this->dueNow()]), 'retention')->visible($used),
        ];
    }

    /**
     * The fields of the dialog of a retention period: the period, and – when it lets the nightly run delete more than now –
     * the warning and the sentence to type.
     *
     * @return list<mixed>
     */
    private function retentionFields(string $key, string $label, string $hint, int $min, int $max): array
    {
        $due = fn (Get $get) => $this->retentionDue($key, $get($key));

        return [
            TextInput::make($key)->label($label)->helperText($hint)->numeric()->integer()->minValue($min)->maxValue($max)->required()->live(onBlur: true),
            Text::make(fn (Get $get) => ($d = $due($get)) !== null ? __('accounting.retention.warning', ['what' => Retention::counts($d['receipts'], $d['ibans'])]) : '')
                ->color('danger')->visible(fn (Get $get) => $due($get) !== null),
            TextInput::make('retention_confirmation')
                ->label(fn (Get $get) => ($d = $due($get)) !== null ? __('accounting.retention.confirm', ['sentence' => Retention::confirmation($d['receipts'], $d['ibans'])]) : '')
                ->visible(fn (Get $get) => $due($get) !== null)->required(fn (Get $get) => $due($get) !== null)
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($due, $get) {
                    if (($d = $due($get)) !== null && trim((string) $value) !== Retention::confirmation($d['receipts'], $d['ibans'])) {
                        $fail(__('accounting.errors.confirmation'));
                    }
                }),
        ];
    }

    /**
     * What the nightly run deletes with this value of the dialog (the other period as saved), if that is more than with the
     * saved periods.
     *
     * @return array{receipts: int, ibans: int}|null
     */
    private function retentionDue(string $key, mixed $value): ?array
    {
        if ($key === Retention::RECEIPT_YEARS) {
            return app(Retention::class)->needsConfirmation(self::period($value, 1) ?? Retention::receiptYears() ?? 7, Retention::ibanDays());
        }

        return app(Retention::class)->needsConfirmation(Retention::receiptYears(), self::period($value, 0) ?? Retention::ibanDays() ?? 0);
    }

    /** A whole number of the dialog not below the minimum, or null while it is not one (typing). */
    private static function period(mixed $value, int $min): ?int
    {
        $raw = trim(is_scalar($value) ? (string) $value : '');

        return ctype_digit($raw) && (int) $raw >= $min ? (int) $raw : null;
    }

    /**
     * Saves the periods; checked again with what is due now – the typed sentence must name what the nightly run will delete.
     *
     * @param  array<string, mixed>  $values
     */
    private function storeRetention(?int $years, ?int $days, array $values): void
    {
        $retention = app(Retention::class);
        $due = $retention->needsConfirmation($years, $days);
        if ($due !== null && $this->undoingSwitch) {
            // N7 (230A): "Undo" sends no typed sentence – say what the earlier period would delete and where to confirm it.
            throw new RuntimeException((string) __('accounting.retention.undo_needs_confirmation', ['what' => Retention::counts($due['receipts'], $due['ibans'])]));
        }
        if ($due !== null && trim((string) ($values['retention_confirmation'] ?? '')) !== Retention::confirmation($due['receipts'], $due['ibans'])) {
            throw new RuntimeException((string) __('accounting.errors.confirmation'));
        }
        $retention->store($years, $days, $due);
    }

    /** What the next nightly run deletes with the saved periods. */
    private function dueNow(): string
    {
        $due = app(Retention::class)->due(Retention::receiptYears(), Retention::ibanDays());

        return Retention::counts($due['receipts'], $due['ibans']);
    }

    /**
     * Switching cost centres on later (0.42, Q38): the series without a cost centre with a tick "create a cost centre" (all
     * ticked), the preview of the lines that move (number and sums per cost centre), then switching on. Opened by the switch
     * "Use cost centres"; closed without finishing, the switch springs back (HasInstantSwitches::unmountAction). Since N5 on
     * this page, for those who may edit the accounting settings (before: administrators in the global settings).
     */
    public function switchOnCostCentersAction(): Action
    {
        $preview = fn (Get $get) => app(CostCenterSwitch::class)->preview(self::seriesIds($get('create')));

        return Action::make('switchOnCostCenters')->label(__('accounting.cost_center_switch.action'))->icon('heroicon-o-squares-plus')->color('gray')
            ->visible(fn () => static::canAccess() && Accounting::used() && ! Accounting::costCenters())
            ->modalHeading(__('accounting.cost_center_switch.heading'))->modalDescription(__('accounting.cost_center_switch.hint'))->modalWidth('2xl')
            ->modalSubmitActionLabel(__('accounting.cost_center_switch.submit'))
            ->fillForm(fn () => ['create' => EventSeries::query()->whereNull('cost_center_id')->pluck('id')->map(fn (mixed $id) => is_numeric($id) ? (int) $id : 0)->all()])
            ->schema([
                CheckboxList::make('create')->label(__('accounting.cost_center_switch.create'))->live()
                    ->options(fn () => EventSeries::query()->whereNull('cost_center_id')->withCount('events')->orderBy('name')->get()
                        ->mapWithKeys(fn (EventSeries $s) => [$s->id => __('accounting.cost_center_switch.series', ['series' => $s->name, 'count' => is_numeric($count = $s->getAttribute('events_count')) ? (int) $count : 0, 'center' => mb_substr(trim($s->name), 0, 120)])])->all()),
                Text::make(fn (Get $get) => self::previewText($preview($get)))->extraAttributes(['style' => 'white-space: pre-line']),
            ])
            ->action(function (array $data) {
                $person = auth()->user();
                // Refused (e.g. switched on meanwhile by somebody else): the reason is shown, nothing changes.
                $done = CostCenterResource::attempt(fn () => app(CostCenterSwitch::class)->switchOn(self::seriesIds($data['create'] ?? []), $person instanceof Person ? $person : null));
                if ($done === null) {
                    $this->redirect(static::getUrl());

                    return;
                }
                Notification::make()->title(trans_choice('accounting.cost_center_switch.done', count($done['bookings']), ['count' => count($done['bookings']), 'lines' => $done['lines']]))->success()->send();
                $this->redirect(static::getUrl()); // N5: the menu shows the cost centres at once
            });
    }

    /** @return list<int> the ids of the series ticked in the set-up dialog */
    private static function seriesIds(mixed $value): array
    {
        return array_values(array_map(intval(...), array_filter(is_array($value) ? $value : [], is_numeric(...))));
    }

    /** @param  array{series: list<array{series: EventSeries, events: int, create: bool, cost_center: string|null, target: int|null, sums: array{lines: int, income: int, expense: int, deferred: int}}>, moves: list<mixed>, total: array{lines: int, income: int, expense: int, deferred: int}}  $preview */
    public static function previewText(array $preview): string
    {
        if ($preview['moves'] === []) {
            return __('accounting.cost_center_switch.nothing');
        }
        $rows = [];
        $seen = [];
        foreach ($preview['series'] as $row) {
            if ($row['target'] === null || $row['sums']['lines'] === 0 || isset($seen[$row['target']])) {
                continue;
            }
            $seen[$row['target']] = true;
            $rows[] = __('accounting.cost_center_switch.row', ['center' => (string) $row['cost_center'], 'lines' => $row['sums']['lines'], 'income' => Money::format($row['sums']['income']),
                'expense' => Money::format($row['sums']['expense']), 'deferred' => Money::format($row['sums']['deferred'])]);
        }
        $rows[] = __('accounting.cost_center_switch.total', ['lines' => $preview['total']['lines'], 'standard' => CostCenter::default()->name]);

        return implode("\n", $rows);
    }
}
