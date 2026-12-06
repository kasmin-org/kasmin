<?php

namespace App\Filament\Resources\JournalEntries;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Support\AccountingFields;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\BookingDate;
use App\Filament\Support\InArea;
use App\Filament\Support\Money as MoneyInput;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Organisation;
use App\Models\Period;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * The journal (E1): every booking with its lines. Typed-in bookings have any number of lines (split bookings);
 * bookings are never changed, only reversed.
 */
class JournalEntryResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = JournalEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.journal');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * The form of a typed-in booking.
     *
     * @return list<Component|Field>
     */
    public static function entrySchema(): array
    {
        // Not "Unclear payments": Kasmin keeps it from the payments (R18); not the deferrals of deposits: Kasmin keeps them (0.33).
        $accounts = fn () => Account::query()->where('active', true)->where(fn ($query) => $query->whereNull('system_key')->orWhereNotIn('system_key', ['suspense', ...array_values(Deferrals::ACCOUNTS)]))
            ->orderBy('sort')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();
        $isResult = fn ($get) => in_array(Account::query()->whereKey((int) $get('account'))->value('type'), ['income', 'expense'], true);
        $isFund = fn ($get) => Account::query()->whereKey((int) $get('account'))->value('system_key') === 'funds';
        $isPersonal = fn ($get) => in_array(Account::query()->whereKey((int) $get('account'))->value('system_key'), Journal::PERSONAL, true);
        $isPerSupplier = fn ($get) => in_array(Account::query()->whereKey((int) $get('account'))->value('system_key'), Journal::PER_SUPPLIER, true);
        $isPerOrganisation = fn ($get) => in_array(Account::query()->whereKey((int) $get('account'))->value('system_key'), Journal::PER_ORGANISATION, true);

        return [
            BookingDate::make('date', __('accounting.date'))->required()->default(LocalTime::today()),
            TextInput::make('text')->label(__('accounting.text'))->required()->maxLength(250),
            TextInput::make('receipt')->label(__('accounting.receipt'))->maxLength(120),
            // A new upload only: a path typed into the state of the form is refused (no other file of the installation).
            FileUpload::make('receipt_path')->label(__('accounting.receipt_file'))->disk('local')->directory('receipts')->visibility('private')->preventFilePathTampering()
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/heic'])->maxSize(10240),
            Repeater::make('lines')->label(__('accounting.lines'))->minItems(2)->defaultItems(2)->columns(['md' => 5])->addActionLabel(__('accounting.add_line'))->schema([
                Select::make('account')->label(__('accounting.account'))->required()->searchable()->options($accounts)->live()->columnSpan(['md' => 2]),
                MoneyInput::input('debit', __('accounting.debit')),
                MoneyInput::input('credit', __('accounting.credit')),
                Select::make('cost_center')->searchable()->label(__('accounting.cost_center'))->visible(fn ($get) => Accounting::costCenters() && $isResult($get))
                    ->options(fn ($get) => CostCenter::query()->whereHas('periods', fn ($q) => $q->whereKey(Period::of($get('../../date') ?? LocalTime::today())->id ?? 0))->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder(__('accounting.cost_centers.default_placeholder'))->live(),
                // The event of the line (0.33): only events of the cost centre chosen; empty cost centre: the one of the event.
                Select::make('event')->label(__('accounting.event'))->visible($isResult)->searchable()
                    ->options(fn ($get) => AccountingFields::events(filled($get('cost_center')) ? (int) $get('cost_center') : null))
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('accounting.event_hint')),
                Select::make('fund')->searchable()->label(__('accounting.fund'))->visible(fn ($get) => Accounting::funds() && $isFund($get))
                    ->options(fn () => Fund::query()->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('person_id')->label(__('accounting.reports.person'))->visible($isPersonal)->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Person::query()->whereNull('anonymised_at')->where(fn ($query) => $query->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))->limit(30)->get()->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName()])->all())
                    ->getOptionLabelUsing(fn ($value) => Person::query()->whereKey((int) $value)->first()?->fullName()),
                Select::make('supplier_id')->label(__('accounting.suppliers.singular'))->visible($isPerSupplier)->searchable()
                    ->options(fn () => Organisation::query()->suppliers()->orderBy('name')->pluck('name', 'id')->all()),
                // Instead of a person: an organisation of the address book on its receivables and credits (V11).
                Select::make('organisation_id')->label(__('organisations.singular'))->visible($isPerOrganisation)->searchable()
                    ->options(fn () => Organisation::query()->customers()->orderBy('name')->pluck('name', 'id')->all()),
                TextInput::make('text')->label(__('accounting.line_text'))->maxLength(250)->columnSpan(['md' => 2]),
            ]),
            Text::make(__('accounting.entry_hint')),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('number', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->with('lines.account'))->columns([
            TextColumn::make('number')->label(__('accounting.number_short'))->sortable(),
            TextColumn::make('date')->label(__('accounting.date'))->date()->sortable(),
            TextColumn::make('text')->label(__('accounting.text'))->searchable()->wrap()
                ->description(fn (JournalEntry $record) => $record->lines->map(fn (JournalLine $l) => ($l->debit_cents > 0 ? '' : '  ← ').$l->account?->name)->implode(' · ')),
            TextColumn::make('kind')->label(__('accounting.kind'))->badge()->formatStateUsing(fn (string $state) => __('accounting.kinds.'.$state)),
            TextColumn::make('total')->label(__('accounting.amount'))->alignEnd()->state(fn (JournalEntry $record) => Money::format($record->totalCents())),
        ])->filters([
            SelectFilter::make('kind')->label(__('accounting.kind'))->options(__('accounting.kinds')),
            SelectFilter::make('for_event')->label(__('accounting.event'))->options(fn () => AccountingFields::bookedEvents())->searchable()
                ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('lines', fn ($l) => $l->where('event_id', (int) $data['value'])) : $query),
            SelectFilter::make('in_period')->searchable()->label(__('accounting.period'))->options(fn () => Period::query()->latest('starts_on')->pluck('name', 'id')->all())
                ->query(fn (Builder $query, array $data) => ($p = Period::query()->whereKey((int) ($data['value'] ?? 0))->first()) !== null ? $query->whereBetween('date', [$p->starts_on->toDateString(), $p->ends_on->toDateString()]) : $query),
            SelectFilter::make('on_account')->searchable()->label(__('accounting.account'))->options(fn () => Account::query()->orderBy('sort')->pluck('name', 'id')->all())
                ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('lines', fn ($l) => $l->where('account_id', $data['value'])) : $query),
        ])->recordActions([
            Action::make('lines')->label(__('accounting.show'))->icon('heroicon-o-eye')->color('gray')->modalSubmitAction(false)
                ->modalContent(fn (JournalEntry $record) => new HtmlString(view('filament.accounting.entry', ['entry' => $record->load('lines.account', 'lines.costCenter', 'lines.fund', 'lines.person', 'lines.supplier', 'lines.organisation', 'lines.event', 'lines.deferredAccount'),
                    'by' => Person::query()->find($record->created_by_id)])->render())),
            // Auditors too: the receipt belongs to the booking (the view is logged).
            Action::make('receipt')->label(__('statements.receipt.show'))->icon('heroicon-o-paper-clip')->color('gray')
                ->visible(fn (JournalEntry $record) => $record->receipt_path !== null)
                ->url(fn (JournalEntry $record) => route('admin.journal-entries.receipt', $record->id))->openUrlInNewTab(),
            Action::make('reverse')->label(__('accounting.reverse'))->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->modalDescription(__('accounting.reverse_hint'))->modalSubmitActionLabel(__('accounting.reverse'))
                ->visible(fn (JournalEntry $record) => self::canCreate() && Journal::reversible($record))
                // The day of the booking while its period is open, else today.
                ->fillForm(fn (JournalEntry $record) => ['date' => (Period::of($record->date)?->isClosed() === false ? $record->date : LocalTime::today())->toDateString()])
                ->schema([BookingDate::make('date', __('accounting.date'))->required()])
                ->action(fn (JournalEntry $record, array $data) => CostCenterResource::attempt(fn () => app(Journal::class)->reverse($record, null, $data['date'] ?? null))),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageJournalEntries::route('/')];
    }
}
