<?php

namespace App\Filament\Resources\MembershipTypes;

use App\Filament\Resources\MembershipTypes\Pages\ManageMembershipTypes;
use App\Filament\Support\AccountingFields;
use App\Filament\Support\CheckOnBlur;
use App\Filament\Support\FormFunction;
use App\Filament\Support\InArea;
use App\Filament\Support\Money;
use App\Filament\Support\MoreFunctions;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Auth\Permissions;
use App\Support\Finance\FirstYearFees;
use App\Support\Records\UniqueName;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Membership types with their yearly fee (PE).
 */
class MembershipTypeResource extends Resource
{
    use InArea;

    protected static ?string $model = MembershipType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    public static function getModelLabel(): string
    {
        return __('admin.finance.membership_type');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.finance.membership_types');
    }

    public static function canViewAny(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && (Permissions::allows($person, 'people', 'edit') || Permissions::allows($person, 'finance', 'edit'));
    }

    /**
     * A type needs a name and whether its members pay a fee, with the amount. Everything else few organisations need comes with a button
     * (MoreFunctions) and is shown by itself once it is used.
     */
    public static function form(Schema $schema): Schema
    {
        $fee = fn (callable $get): bool => (bool) $get('pays_fee');
        $interval = fn (callable $get): string => is_string($get('fee_interval')) && in_array($get('fee_interval'), MembershipType::INTERVALS, true) ? $get('fee_interval') : 'year';

        return $schema->components([
            TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(150)->rule(fn (?MembershipType $record) => new UniqueName(MembershipType::query(), $record?->getKey()))->columnSpanFull(),
            Checkbox::make('pays_fee')->label(__('admin.finance.membership_fee'))->helperText(__('memberships.membership_fee_hint'))->live(),
            Money::input('fee_cents', __('admin.finance.yearly_fee'))->label(fn (Get $get) => __('memberships.fee_per.'.$interval($get)))->visible(fn (Get $get) => $fee($get))
                ->required(fn (Get $get) => $fee($get)),
            ...MoreFunctions::make('type_functions', [
                new FormFunction('fee_run', __('memberships.fee_section'), [
                    Select::make('fee_interval')->label(__('memberships.fee_interval'))->options(__('memberships.fee_intervals'))->required()->live()->helperText(__('memberships.fee_interval_hint'))
                        // The fee as an instalment of an event is a yearly fee (as in REST and MCP).
                        ->rule(fn (?MembershipType $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                            if ($record !== null && $value !== 'year' && ($event = $record->eventInstalmentTitle()) !== null) {
                                $fail(__('memberships.interval_event_instalment', ['event' => $event]));
                            }
                        })
                        ->afterStateUpdated(fn (mixed $state, Set $set, Get $get) => $state !== 'year' && $get('fee_run') === 'manual' ? $set('fee_run', 'start') : null),
                    Select::make('fee_run')->label(__('memberships.fee_run'))->required()->live()
                        ->options(fn (Get $get) => array_filter((array) __('memberships.fee_runs'), fn ($key) => $key !== 'manual' || $get('fee_interval') === 'year', ARRAY_FILTER_USE_KEY))
                        ->helperText(fn (Get $get) => __('memberships.fee_run_hints.'.(in_array($get('fee_run'), MembershipType::RUNS, true) ? $get('fee_run') : 'manual'))),
                    TextInput::make('fee_run_days')->label(__('memberships.fee_run_days'))->numeric()->integer()->minValue(1)->maxValue(365)->suffix(__('memberships.days'))
                        ->visible(fn (Get $get) => $get('fee_run') === 'before')->required(fn (Get $get) => $get('fee_run') === 'before'),
                    // Joining in the middle of a shorter period – by months or the full first period.
                    Select::make('first_period')->label(__('memberships.first_period'))->options(__('memberships.first_periods'))->required()->live()
                        ->visible(fn (Get $get) => $get('fee_interval') !== 'year')
                        ->helperText(fn (Get $get) => __('memberships.first_period_hints.'.($get('first_period') === 'full' ? 'full' : 'months'))),
                    // Whether the invoices Kasmin makes by itself wait for the approvers.
                    Checkbox::make('fee_approval')->label(__('memberships.fee_approval'))->helperText(__('memberships.fee_approval_hint'))->inline(false)
                        ->visible(fn (Get $get) => in_array($get('fee_run'), ['start', 'before'], true)),
                    TextInput::make('fee_due_days')->label(__('memberships.fee_due_days'))->numeric()->integer()->minValue(0)->maxValue(365)->suffix(__('memberships.days'))
                        ->placeholder(fn () => (string) Settings::int('invoice_due_days'))->helperText(fn () => __('memberships.due_days_hint', ['days' => Settings::int('invoice_due_days')])),
                ], ['fee_interval' => 'year', 'fee_run' => 'manual', 'fee_run_days' => 0, 'first_period' => 'months', 'fee_approval' => 1, 'fee_due_days' => null],
                    ['fee_interval' => 'year', 'fee_run' => 'manual', 'first_period' => 'months', 'fee_approval' => 1],
                    available: $fee, filled: fn (callable $get): bool => $fee($get) && ($interval($get) !== 'year' || ! in_array($get('fee_run'), [null, 'manual'], true)
                        || $get('first_period') === 'full' || filled($get('fee_due_days')))),
                // The fee of the year of joining: only for the yearly interval; shorter periods charge by months.
                new FormFunction('first_year', __('memberships.first_year'), [
                    Select::make('first_year')->label(__('memberships.first_year'))->options(__('memberships.first_year_choices'))->required()->live()
                        ->helperText(fn (Get $get) => __('memberships.first_year_hints.'.(in_array($get('first_year'), FirstYearFees::RULES, true) ? $get('first_year') : 'full'))),
                    CheckOnBlur::apply(TextInput::make('first_year_from'))->label(__('memberships.first_year_from'))->visible(fn (Get $get) => $get('first_year') === 'cutoff')->required(fn (Get $get) => $get('first_year') === 'cutoff')
                        ->placeholder('01.07')->helperText(__('memberships.first_year_from_hint'))->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (self::dayOfYear($value) === null) {
                                $fail(__('memberships.first_year_from_invalid'));
                            }
                        })
                        ->formatStateUsing(fn ($state) => is_string($state) && preg_match('/^(\d{2})-(\d{2})$/', $state, $m) === 1 ? $m[2].'.'.$m[1] : $state)
                        ->dehydrateStateUsing(fn ($state) => self::dayOfYear($state) ?? '07-01'),
                    TextInput::make('first_year_percent')->label(__('memberships.first_year_percent'))->numeric()->minValue(0)->maxValue(100)->suffix('%')
                        ->visible(fn (Get $get) => $get('first_year') === 'cutoff')->required(fn (Get $get) => $get('first_year') === 'cutoff'),
                ], ['first_year' => 'full'], ['first_year' => 'cutoff', 'first_year_from' => '01.07', 'first_year_percent' => 50],
                    available: fn (callable $get): bool => $fee($get) && $interval($get) === 'year',
                    filled: fn (callable $get): bool => $fee($get) && $interval($get) === 'year' && ! in_array($get('first_year'), [null, 'full'], true)),
                // Some days after the last reminder of an unpaid fee invoice the membership is proposed for ending (with approval).
                new FormFunction('nonpayment', __('memberships.nonpayment_title'), [
                    TextInput::make('nonpayment_end_days')->label(__('memberships.nonpayment_end_days'))->numeric()->integer()->required()->minValue(1)->maxValue(365)
                        ->suffix(__('memberships.nonpayment_suffix'))->helperText(__('memberships.nonpayment_hint'))->columnSpanFull(),
                ], ['nonpayment_end_days' => null], ['nonpayment_end_days' => 14], available: $fee, filled: fn (callable $get): bool => $fee($get) && (int) self::number($get('nonpayment_end_days')) > 0),
                // The joining fee is independent of the membership fee; its invoice is made at once.
                new FormFunction('joining_fee', __('memberships.joining_fee'), [
                    Money::input('joining_fee_cents', __('memberships.joining_fee'))->helperText(__('memberships.joining_fee_amount_hint'))->required(),
                    TextInput::make('joining_fee_installments')->label(__('memberships.joining_fee_installments'))->numeric()->integer()->minValue(1)->maxValue(20)->required()
                        ->helperText(__('memberships.joining_fee_instalments_hint')),
                    TextInput::make('joining_fee_due_days')->label(__('memberships.joining_fee_due_days'))->numeric()->integer()->minValue(0)->maxValue(365)->suffix(__('memberships.days'))
                        ->placeholder(fn () => (string) Settings::int('invoice_due_days'))->helperText(fn () => __('memberships.due_days_hint', ['days' => Settings::int('invoice_due_days')])),
                ], ['joining_fee_cents' => 0, 'joining_fee_installments' => 1, 'joining_fee_due_days' => null], ['joining_fee_installments' => 1]),
                // Every type has an income account – Membership fees unless another one is chosen; only while the accounting is used.
                new FormFunction('booking', __('memberships.booking_title'), [
                    AccountingFields::revenueAccount(__('accounting.fields.type_revenue_help'))->required(),
                    AccountingFields::costCenter(__('accounting.fields.type_cost_center_hint')),
                ], ['revenue_account_id' => self::standardAccount(), 'cost_center_id' => null], ['revenue_account_id' => self::standardAccount()],
                    available: fn (): bool => Accounting::used(),
                    filled: fn (callable $get): bool => Accounting::used() && ((filled($get('revenue_account_id')) && (int) self::number($get('revenue_account_id')) !== self::standardAccount()) || filled($get('cost_center_id'))),
                    mayEdit: fn (): bool => Accounting::used()),
                // What people consent to when a registration makes them members of this type for the duration of an event.
                new FormFunction('consent', __('event_memberships.consent_text'), [
                    Textarea::make('consent_text')->label(__('event_memberships.consent_text'))->rows(3)->maxLength(2000)->columnSpanFull()
                        ->placeholder(fn (Get $get) => __('event_memberships.consent_default', ['type' => self::text($get('name'))]))->helperText(__('event_memberships.consent_text_hint')),
                ], ['consent_text' => null]),
            ], fn (): bool => true),
        ]);
    }

    private static function standardAccount(): ?int
    {
        return once(fn (): ?int => MembershipType::defaultRevenueAccountId());
    }

    private static function number(mixed $state): float
    {
        return is_numeric($state) ? (float) $state : 0.0;
    }

    private static function text(mixed $state): string
    {
        return is_scalar($state) ? (string) $state : '';
    }

    /** "1.7." or "01.07" as it is stored, "07-01"; null for anything that is no day of a year. */
    public static function dayOfYear(mixed $state): ?string
    {
        if (is_string($state) && preg_match('/^\s*(\d{1,2})\.(\d{1,2})\.?\s*$/', $state, $m) === 1 && checkdate((int) $m[2], (int) $m[1], 2024)) {
            return sprintf('%02d-%02d', (int) $m[2], (int) $m[1]);
        }

        return null;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->columns([
            TextColumn::make('name')->label(__('admin.finance.membership_type'))->state(fn (MembershipType $record) => $record->label()),
            IconColumn::make('pays_fee')->label(__('admin.finance.membership_fee'))->boolean(),
            TextColumn::make('fee_cents')->label(__('memberships.fee'))->alignEnd()->formatStateUsing(fn ($state) => Invoice::money((int) $state)),
            // The period one fee is for and when its invoices are made.
            TextColumn::make('fee_interval')->label(__('memberships.fee_interval'))->toggleable()
                ->formatStateUsing(fn (MembershipType $record) => ! $record->pays_fee ? '–' : __('memberships.fee_intervals.'.$record->fee_interval).' · '.__('memberships.fee_run_short.'.$record->fee_run, ['days' => $record->fee_run_days])),
            TextColumn::make('joining_fee_cents')->label(__('memberships.joining_fee'))->alignEnd()->toggleable()
                ->formatStateUsing(fn ($state, MembershipType $record) => (int) $state === 0 ? '–' : Invoice::money((int) $state).($record->joining_fee_installments > 1 ? ' / '.$record->joining_fee_installments : '')),
            TextColumn::make('first_year')->label(__('memberships.first_year'))->toggleable()->formatStateUsing(fn ($state) => __('memberships.first_year_choices.'.$state)),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMembershipTypes::route('/')];
    }
}
