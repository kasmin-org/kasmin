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
use App\Support\Records\UniqueName;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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
            Toggle::make('pays_fee')->label(__('admin.finance.membership_fee'))->helperText(__('admin.finance.membership_fee_hint'))->live(),
            Money::input('fee_cents', __('admin.finance.yearly_fee'))->visible(fn ($get) => (bool) $get('pays_fee'))
                ->label(fn ($get) => $get('validity') === 'event' ? __('event_memberships.fee') : __('admin.finance.yearly_fee')),
            Textarea::make('consent_text')->label(__('event_memberships.consent_text'))->rows(3)->maxLength(2000)->columnSpanFull()->visible(fn ($get) => $get('validity') === 'event')
                ->placeholder(fn ($get) => __('event_memberships.consent_default', ['type' => (string) $get('name')]))->helperText(__('event_memberships.consent_text_hint')),
            // Package 16 (5b): the income account is required, Membership fees preselected (MembershipType::defaultRevenueAccountId()).
            AccountingFields::revenueAccount(__('accounting.fields.type_revenue_help'))->visible(fn ($get) => (bool) $get('pays_fee'))
                ->required()->default(fn () => MembershipType::defaultRevenueAccountId()),
            AccountingFields::costCenter(__('accounting.fields.type_cost_center_hint'))->visible(fn ($get) => (bool) $get('pays_fee') && Settings::bool('use_cost_centers')),
            // V18: joining fee and the fee of the year of joining.
            Section::make(__('memberships.first_year'))->visible(fn ($get) => (bool) $get('pays_fee') && $get('validity') !== 'event')->columns(['md' => 3])->columnSpanFull()->schema([
                Select::make('first_year')->label(__('memberships.first_year'))->options(__('memberships.first_year_options'))->default('full')->required()->live()->helperText(__('memberships.first_year_hint')),
                TextInput::make('first_year_from')->label(__('memberships.first_year_from'))->visible(fn ($get) => $get('first_year') === 'cutoff')->required(fn ($get) => $get('first_year') === 'cutoff')
                    ->placeholder('01.07')->helperText(__('memberships.first_year_from_hint'))->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        if (self::dayOfYear($value) === null) {
                            $fail(__('memberships.first_year_from_invalid'));
                        }
                    })
                    ->formatStateUsing(fn ($state) => is_string($state) && preg_match('/^(\d{2})-(\d{2})$/', $state, $m) === 1 ? $m[2].'.'.$m[1] : $state)
                    ->dehydrateStateUsing(fn ($state) => self::dayOfYear($state) ?? '07-01'),
                TextInput::make('first_year_percent')->label(__('memberships.first_year_percent'))->numeric()->minValue(0)->maxValue(100)->default(50)->suffix('%')
                    ->visible(fn ($get) => $get('first_year') === 'cutoff')->required(fn ($get) => $get('first_year') === 'cutoff'),
            ]),
            Section::make(__('memberships.joining_fee'))->visible(fn ($get) => (bool) $get('pays_fee') && $get('validity') !== 'event')->columns(['md' => 2])->columnSpanFull()->schema([
                Money::input('joining_fee_cents', __('memberships.joining_fee'))->helperText(__('memberships.joining_fee_hint')),
                TextInput::make('joining_fee_installments')->label(__('memberships.joining_fee_installments'))->numeric()->integer()->minValue(1)->maxValue(20)->default(1)->required()
                    ->helperText(__('memberships.joining_fee_installments_hint')),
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
            TextColumn::make('fee_cents')->label(__('admin.finance.yearly_fee'))->alignEnd()->formatStateUsing(fn ($state) => Invoice::money((int) $state)),
            TextColumn::make('joining_fee_cents')->label(__('memberships.joining_fee'))->alignEnd()->toggleable()
                ->formatStateUsing(fn ($state, MembershipType $record) => (int) $state === 0 ? '–' : Invoice::money((int) $state).($record->joining_fee_installments > 1 ? ' / '.$record->joining_fee_installments : '')),
            TextColumn::make('first_year')->label(__('memberships.first_year'))->toggleable()->formatStateUsing(fn ($state) => __('memberships.first_year_options.'.$state)),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMembershipTypes::route('/')];
    }
}
