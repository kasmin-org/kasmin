<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Filament\Support\SettingsPage;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Chart;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Retention;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Settings of the accounting (R7, R34, R38, 0.33): "use accounting", the four-eyes principle of expense claims and the
 * retention of receipt files and IBAN copies. For the finance roles (Finance – edit), like the invoice settings; the switches "use cost
 * centres" and "use funds" stay in the global settings.
 */
class AccountingSettingsPage extends SettingsPage
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $slug = 'settings/accounting';

    /** @var array<string, array{receipts: int, ibans: int}|null> what a change of the retention would delete, per request */
    private array $retentionChecks = [];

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

    /** The switches are saved in saved(), with the audit of Accounting::set and FourEyes::set. */
    protected static function switches(): array
    {
        return [];
    }

    protected static function section(): string
    {
        return 'accounting';
    }

    protected function sections(): array
    {
        return [
            // 0.33: off = only invoicing; switched off only while nothing is booked (and no claim or supplier invoice is open).
            Section::make(__('accounting.switch.use_section'))->description(__('accounting.switch.use_intro'))->schema([
                Toggle::make('use_accounting')->label(__('accounting.switch.use'))->helperText(__('accounting.switch.use_hint'))
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if (! $value && Accounting::used() && ($why = Accounting::whyAccountingStays()) !== null) {
                            $fail($why);
                        }
                    }),
            ]),
            // Package 19: account numbers only for those who need them (the export for accounting software).
            Section::make(__('chart.numbers.section'))->visible(fn () => Accounting::used())->schema([
                Toggle::make(Chart::NUMBERS)->label(__('chart.numbers.use'))->helperText(__('chart.numbers.hint')),
            ]),
            Section::make(__('accounting.expenses.settings.section'))->visible(fn () => Accounting::used())->schema([
                Toggle::make(FourEyes::SETTING)->label(__('accounting.expenses.settings.four_eyes'))
                    ->hintIcon('heroicon-m-question-mark-circle', __('accounting.expenses.settings.four_eyes_hint'))
                    ->helperText(function () {
                        $approvers = FourEyes::approvers();

                        return trans_choice('accounting.four_eyes.approvers', $approvers->count(), ['count' => $approvers->count(),
                            'names' => $approvers->map(fn (Person $person) => $person->fullName())->implode(', ')]);
                    })
                    // Only with two people who can approve (R34); a principle that is on already stays on (a notification says why).
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if ($value && ! FourEyes::on() && ($why = FourEyes::whyNot()) !== null) {
                            $fail($why);
                        }
                    }),
            ]),
            // R38: receipt files and IBAN copies; a change that lets the nightly run delete more needs the typed sentence.
            Section::make(__('accounting.retention.section'))->visible(fn () => Accounting::used())->description(fn () => __('accounting.retention.intro').' '.__('accounting.retention.current', ['what' => $this->dueNow()]))
                ->columns(['md' => 2])->schema([
                    Toggle::make('retention_receipts')->label(__('accounting.retention.receipts'))->live()->helperText(__('accounting.retention.receipts_hint')),
                    TextInput::make(Retention::RECEIPT_YEARS)->label(__('accounting.retention.receipt_years'))->numeric()->integer()->minValue(1)->maxValue(30)
                        ->live(onBlur: true)->visible(fn (Get $get) => (bool) $get('retention_receipts'))->required(fn (Get $get) => (bool) $get('retention_receipts'))
                        ->helperText(__('accounting.retention.receipt_years_hint')),
                    Toggle::make('retention_ibans')->label(__('accounting.retention.ibans'))->live()->helperText(__('accounting.retention.ibans_hint')),
                    TextInput::make(Retention::IBAN_DAYS)->label(__('accounting.retention.iban_days_latest'))->numeric()->integer()->minValue(0)->maxValue(3650)
                        ->live(onBlur: true)->visible(fn (Get $get) => (bool) $get('retention_ibans'))->required(fn (Get $get) => (bool) $get('retention_ibans'))
                        ->helperText(__('accounting.retention.iban_days_latest_hint')),
                    Text::make(fn (Get $get) => ($due = $this->retentionCheck($get)) !== null ? __('accounting.retention.warning', ['what' => Retention::counts($due['receipts'], $due['ibans'])]) : '')
                        ->color('danger')->visible(fn (Get $get) => $this->retentionCheck($get) !== null)->columnSpanFull(),
                    TextInput::make('retention_confirmation')->columnSpanFull()
                        ->label(fn (Get $get) => ($due = $this->retentionCheck($get)) !== null ? __('accounting.retention.confirm', ['sentence' => Retention::confirmation($due['receipts'], $due['ibans'])]) : '')
                        ->visible(fn (Get $get) => $this->retentionCheck($get) !== null)->required(fn (Get $get) => $this->retentionCheck($get) !== null)
                        ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                            $due = $this->retentionCheck($get);
                            if ($due !== null && trim((string) $value) !== Retention::confirmation($due['receipts'], $due['ibans'])) {
                                $fail(__('accounting.errors.confirmation'));
                            }
                        }),
                ]),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function filling(array &$data): void
    {
        $data['use_accounting'] = Accounting::used();
        $data[FourEyes::SETTING] = FourEyes::on();
        $data[Chart::NUMBERS] = Chart::numbers();
        $years = Retention::receiptYears();
        $days = Retention::ibanDays();
        $data['retention_receipts'] = $years !== null;
        $data[Retention::RECEIPT_YEARS] = $years ?? 7;
        $data['retention_ibans'] = $days !== null;
        $data[Retention::IBAN_DAYS] = $days ?? Retention::IBAN_DEFAULT_DAYS;
        $data['retention_confirmation'] = null;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when the typed sentence no longer names what will be deleted
     */
    protected function saved(array $data): void
    {
        if (array_key_exists('use_accounting', $data)) {
            try {
                Accounting::set((bool) $data['use_accounting'], 'accounting');
            } catch (AccountingException $e) {
                throw ValidationException::withMessages(['data.use_accounting' => $e->getMessage()]);
            }
        }
        if (array_key_exists(FourEyes::SETTING, $data)) {
            FourEyes::set((bool) $data[FourEyes::SETTING], 'accounting');
        }
        if (array_key_exists(Chart::NUMBERS, $data)) {
            Chart::setNumbers((bool) $data[Chart::NUMBERS], 'accounting');
        }
        if (! array_key_exists('retention_receipts', $data)) {
            return; // hidden while the accounting is switched off: the retention stays as it is
        }
        [$years, $days] = $this->periods(fn (string $key) => $data[$key] ?? null);
        // Checked again with what is due now: the typed sentence must name what the nightly run will delete.
        $retention = app(Retention::class);
        $due = $retention->needsConfirmation($years, $days);
        if ($due !== null && trim((string) ($data['retention_confirmation'] ?? '')) !== Retention::confirmation($due['receipts'], $due['ibans'])) {
            throw ValidationException::withMessages(['data.retention_confirmation' => (string) __('accounting.errors.confirmation')]);
        }
        $retention->store($years, $days, $due);
        $this->data['retention_confirmation'] = null;
        $this->retentionChecks = [];
    }

    /**
     * The retention periods of the form: null for a period that is switched off. While a number is not valid yet (typing),
     * the saved one counts.
     *
     * @param  callable(string): mixed  $get
     * @return array{0: int|null, 1: int|null}
     */
    private function periods(callable $get): array
    {
        $years = null;
        if ($get('retention_receipts')) {
            $raw = trim((string) $get(Retention::RECEIPT_YEARS));
            $years = ctype_digit($raw) && (int) $raw >= 1 ? (int) $raw : (Retention::receiptYears() ?? 7);
        }
        $days = null;
        if ($get('retention_ibans')) {
            $raw = trim((string) $get(Retention::IBAN_DAYS));
            $days = ctype_digit($raw) ? (int) $raw : (Retention::ibanDays() ?? 0);
        }

        return [$years, $days];
    }

    /**
     * What the nightly run deletes with the periods of the form, if that is more than with the saved ones.
     *
     * @return array{receipts: int, ibans: int}|null
     */
    private function retentionCheck(Get $get): ?array
    {
        [$years, $days] = $this->periods(fn (string $key) => $get($key));
        $key = ($years ?? 'never').'|'.($days ?? 'never');
        if (! array_key_exists($key, $this->retentionChecks)) {
            $this->retentionChecks[$key] = app(Retention::class)->needsConfirmation($years, $days);
        }

        return $this->retentionChecks[$key];
    }

    /** What the next nightly run deletes with the saved periods. */
    private function dueNow(): string
    {
        $due = app(Retention::class)->due(Retention::receiptYears(), Retention::ibanDays());

        return Retention::counts($due['receipts'], $due['ibans']);
    }
}
