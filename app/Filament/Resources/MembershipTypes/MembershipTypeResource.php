<?php

namespace App\Filament\Resources\MembershipTypes;

use App\Filament\Resources\MembershipTypes\Pages\ManageMembershipTypes;
use App\Filament\Support\AccountingFields;
use App\Filament\Support\InArea;
use App\Filament\Support\Money;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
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
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Membership types with their yearly fee (PE, PR04).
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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(150)->rule(fn (?MembershipType $record) => new UniqueName(MembershipType::query(), $record?->getKey())),
            // V3: open-ended (value "year") or for the duration of an event; fixed once the type has memberships. Package 16: the
            // field is called "Duration", "open-ended" replaces "a calendar year" (the value stays).
            Select::make('validity')->label(__('event_memberships.duration'))->options(__('event_memberships.durations'))->default('year')->required()->live()
                ->disabled(fn (?MembershipType $record) => $record !== null && Membership::query()->where('membership_type_id', $record->id)->exists())
                ->helperText(fn (?MembershipType $record, Get $get) => $record !== null && Membership::query()->where('membership_type_id', $record->id)->exists()
                    ? __('event_memberships.duration_locked') : __('event_memberships.duration_hints.'.($get('validity') === 'event' ? 'event' : 'year'))),
            // Package 16 (5b): "Pays a fee" is "Membership fee", with what happens to those who do not pay.
            Checkbox::make('pays_fee')->label(__('admin.finance.membership_fee'))->helperText(__('memberships.membership_fee_hint'))->live(),
            // Package 17: the interval of the fee and when its invoices are made.
            Section::make(__('memberships.fee_section'))->visible(fn (Get $get) => (bool) $get('pays_fee'))->columns(['md' => 2])->columnSpanFull()->schema([
                Select::make('fee_interval')->label(__('memberships.fee_interval'))->options(__('memberships.fee_intervals'))->default('year')->required()->live()
                    ->visible(fn (Get $get) => $get('validity') !== 'event')->helperText(__('memberships.fee_interval_hint'))
                    // Review of package 17: the fee as an instalment of an event is a yearly fee (as in REST and MCP).
                    ->rule(fn (?MembershipType $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                        if ($record !== null && $value !== 'year' && ($event = $record->eventInstalmentTitle()) !== null) {
                            $fail(__('memberships.interval_event_instalment', ['event' => $event]));
                        }
                    })
                    ->afterStateUpdated(fn (mixed $state, Set $set, Get $get) => $state !== 'year' && $get('fee_run') === 'manual' ? $set('fee_run', 'start') : null),
                Money::input('fee_cents', __('admin.finance.yearly_fee'))
                    ->label(fn (Get $get) => $get('validity') === 'event' ? __('event_memberships.fee') : __('memberships.fee_per.'.(is_string($get('fee_interval')) && in_array($get('fee_interval'), MembershipType::INTERVALS, true) ? $get('fee_interval') : 'year'))),
                Select::make('fee_run')->label(__('memberships.fee_run'))->visible(fn (Get $get) => $get('validity') !== 'event')->required()->live()->default('manual')
                    ->options(fn (Get $get) => array_filter((array) __('memberships.fee_runs'), fn ($key) => $key !== 'manual' || $get('fee_interval') === 'year', ARRAY_FILTER_USE_KEY))
                    ->helperText(fn (Get $get) => __('memberships.fee_run_hints.'.(in_array($get('fee_run'), MembershipType::RUNS, true) ? $get('fee_run') : 'manual'))),
                TextInput::make('fee_run_days')->label(__('memberships.fee_run_days'))->numeric()->integer()->minValue(1)->maxValue(365)->default(30)->suffix(__('memberships.days'))
                    ->visible(fn (Get $get) => $get('validity') !== 'event' && $get('fee_run') === 'before')->required(fn (Get $get) => $get('fee_run') === 'before'),
                // 147C (package 17b): joining in the middle of a shorter period – by months or the full first period.
                Select::make('first_period')->label(__('memberships.first_period'))->options(__('memberships.first_periods'))->default('months')->required()->live()
                    ->visible(fn (Get $get) => $get('validity') !== 'event' && $get('fee_interval') !== 'year')
                    ->helperText(fn (Get $get) => __('memberships.first_period_hints.'.($get('first_period') === 'full' ? 'full' : 'months'))),
                // 148B (package 17b): whether the invoices Kasmin makes by itself wait for the approvers.
                Checkbox::make('fee_approval')->label(__('memberships.fee_approval'))->helperText(__('memberships.fee_approval_hint'))->default(true)->inline(false)
                    ->visible(fn (Get $get) => $get('validity') !== 'event' && in_array($get('fee_run'), ['start', 'before'], true)),
                TextInput::make('fee_due_days')->label(__('memberships.fee_due_days'))->numeric()->integer()->minValue(0)->maxValue(365)->suffix(__('memberships.days'))
                    ->visible(fn (Get $get) => $get('validity') !== 'event')->default(fn () => Settings::int('invoice_due_days'))->placeholder(fn () => (string) Settings::int('invoice_due_days'))
                    ->helperText(fn () => __('memberships.due_days_hint', ['days' => Settings::int('invoice_due_days')])),
                // Package 18: some days after the last reminder of an unpaid fee invoice the membership is proposed for ending
                // (with approval); 14 is the suggestion for a new type, empty or 0 = off (existing types stay off).
                TextInput::make('nonpayment_end_days')->label(__('memberships.nonpayment_end_days'))->numeric()->integer()->minValue(0)->maxValue(365)
                    ->suffix(__('memberships.nonpayment_suffix'))->default(14)->placeholder('–')->visible(fn (Get $get) => $get('validity') !== 'event')
                    ->helperText(__('memberships.nonpayment_hint'))->columnSpanFull(),
            ]),
            Textarea::make('consent_text')->label(__('event_memberships.consent_text'))->rows(3)->maxLength(2000)->columnSpanFull()->visible(fn (Get $get) => $get('validity') === 'event')
                ->placeholder(fn (Get $get) => __('event_memberships.consent_default', ['type' => (string) $get('name')]))->helperText(__('event_memberships.consent_text_hint')),
            // Package 16 (5b): the income account is required, Membership fees preselected (MembershipType::defaultRevenueAccountId()).
            // Package 17: also for a joining fee without a membership fee.
            AccountingFields::revenueAccount(__('accounting.fields.type_revenue_help'))->visible(fn (Get $get) => (bool) $get('pays_fee') || (bool) $get('has_joining_fee'))
                ->required()->default(fn () => MembershipType::defaultRevenueAccountId()),
            AccountingFields::costCenter(__('accounting.fields.type_cost_center_hint'))->visible(fn (Get $get) => ((bool) $get('pays_fee') || (bool) $get('has_joining_fee')) && Settings::bool('use_cost_centers')),
            // V18: the fee of the year of joining – package 17: only for the yearly interval; shorter periods charge by months.
            Section::make(__('memberships.first_year'))->visible(fn (Get $get) => (bool) $get('pays_fee') && $get('validity') !== 'event' && $get('fee_interval') === 'year')->columns(['md' => 3])->columnSpanFull()->schema([
                Select::make('first_year')->label(__('memberships.first_year'))->options(__('memberships.first_year_choices'))->default('full')->required()->live()
                    ->helperText(fn (Get $get) => __('memberships.first_year_hints.'.(in_array($get('first_year'), FirstYearFees::RULES, true) ? $get('first_year') : 'full'))),
                TextInput::make('first_year_from')->label(__('memberships.first_year_from'))->visible(fn (Get $get) => $get('first_year') === 'cutoff')->required(fn (Get $get) => $get('first_year') === 'cutoff')
                    ->placeholder('01.07')->helperText(__('memberships.first_year_from_hint'))->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        if (self::dayOfYear($value) === null) {
                            $fail(__('memberships.first_year_from_invalid'));
                        }
                    })
                    ->formatStateUsing(fn ($state) => is_string($state) && preg_match('/^(\d{2})-(\d{2})$/', $state, $m) === 1 ? $m[2].'.'.$m[1] : $state)
                    ->dehydrateStateUsing(fn ($state) => self::dayOfYear($state) ?? '07-01'),
                TextInput::make('first_year_percent')->label(__('memberships.first_year_percent'))->numeric()->minValue(0)->maxValue(100)->default(50)->suffix('%')
                    ->visible(fn (Get $get) => $get('first_year') === 'cutoff')->required(fn (Get $get) => $get('first_year') === 'cutoff'),
            ]),
            // Package 17: the joining fee has its own switch, independent of the membership fee; its invoice is made at once.
            Section::make(__('memberships.joining_fee'))->visible(fn (Get $get) => $get('validity') !== 'event')->columns(['md' => 3])->columnSpanFull()->schema([
                Checkbox::make('has_joining_fee')->label(__('memberships.has_joining_fee'))->helperText(__('memberships.has_joining_fee_hint'))->live()->dehydrated(false)->columnSpanFull()
                    ->afterStateHydrated(fn (Checkbox $component, ?MembershipType $record) => $component->state($record !== null && $record->joining_fee_cents > 0)),
                Money::input('joining_fee_cents', __('memberships.joining_fee'))->helperText(__('memberships.joining_fee_amount_hint'))
                    ->visible(fn (Get $get) => (bool) $get('has_joining_fee'))->required(fn (Get $get) => (bool) $get('has_joining_fee'))->dehydratedWhenHidden()
                    ->dehydrateStateUsing(fn (mixed $state, Get $get) => (bool) $get('has_joining_fee') && $state !== null && $state !== '' ? Money::toCents($state) : 0),
                TextInput::make('joining_fee_installments')->label(__('memberships.joining_fee_installments'))->numeric()->integer()->minValue(1)->maxValue(20)->default(1)->required()
                    ->visible(fn (Get $get) => (bool) $get('has_joining_fee'))->helperText(__('memberships.joining_fee_instalments_hint')),
                TextInput::make('joining_fee_due_days')->label(__('memberships.joining_fee_due_days'))->numeric()->integer()->minValue(0)->maxValue(365)->suffix(__('memberships.days'))
                    ->visible(fn (Get $get) => (bool) $get('has_joining_fee'))->default(fn () => Settings::int('invoice_due_days'))->placeholder(fn () => (string) Settings::int('invoice_due_days'))
                    ->helperText(fn () => __('memberships.due_days_hint', ['days' => Settings::int('invoice_due_days')])),
            ]),
        ]);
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
            TextColumn::make('validity')->label(__('event_memberships.duration'))->badge()->color(fn ($state) => $state === 'event' ? 'info' : 'gray')->formatStateUsing(fn ($state) => __('event_memberships.durations.'.$state)),
            IconColumn::make('pays_fee')->label(__('admin.finance.membership_fee'))->boolean(),
            TextColumn::make('fee_cents')->label(__('memberships.fee'))->alignEnd()->formatStateUsing(fn ($state) => Invoice::money((int) $state)),
            // Package 17: the period one fee is for and when its invoices are made.
            TextColumn::make('fee_interval')->label(__('memberships.fee_interval'))->toggleable()
                ->formatStateUsing(fn (MembershipType $record) => $record->validity === 'event' ? '–' : __('memberships.fee_intervals.'.$record->fee_interval).' · '.__('memberships.fee_run_short.'.$record->fee_run, ['days' => $record->fee_run_days])),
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
