<?php

namespace App\Filament\Resources\JournalEntries;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Support\AccountingFields;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\BookingDate;
use App\Filament\Support\BookingLinks;
use App\Filament\Support\BulkEdit;
use App\Filament\Support\BulkProperty;
use App\Filament\Support\ExportableColumn;
use App\Filament\Support\InArea;
use App\Filament\Support\Money as MoneyInput;
use App\Filament\Support\PersonPicker;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Organisation;
use App\Models\Period;
use App\Models\Person;
use App\Models\SupplierPayment;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\ActivePeriod;
use App\Support\Accounting\Chart;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\LineChanges;
use App\Support\Accounting\Money;
use App\Support\Accounting\Origins;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\IconSize;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * The journal: every booking with its lines. Typed-in bookings have any number of lines (split bookings);
 * bookings are never changed, only reversed. The central list of the accounting – debit and credit per booking, the
 * origin as a symbol that opens the document, the booking period of the menu as its filter; "Record a booking" offers every
 * kind of booking at one place.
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

    /** The kinds of the simple booking: money that came in, went out, or moved between two own money accounts. */
    public const array SIMPLE_KINDS = ['income', 'expense', 'transfer'];

    /**
     * The simple booking: income or expense, the amount, what it was for (an income or expense account), cash or bank,
     * date, text and receipt – or money moved between two own money accounts (bank to cash box). Without debit and
     * credit: Kasmin makes the two lines (simpleLines()); a cost centre only where cost centres are used.
     *
     * @return list<Component|Field>
     */
    public static function simpleSchema(): array
    {
        $money = ExpenseClaims::moneyAccounts();
        $kind = fn (Get $get): string => is_string($k = $get('kind')) ? $k : 'expense';

        return [
            Radio::make('kind')->label(__('accounting.simple.kind'))->options(fn () => array_combine(self::SIMPLE_KINDS, array_map(fn (string $k) => (string) __('accounting.simple.kinds.'.$k), self::SIMPLE_KINDS)))
                ->default('expense')->required()->inline()->live()->afterStateUpdated(fn (Set $set) => $set('account', null)),
            MoneyInput::input('amount', __('accounting.amount'))->required()->minValue(0.01),
            Select::make('account')->label(fn (Get $get) => __($kind($get) === 'transfer' ? 'accounting.simple.to' : 'accounting.simple.for'))->required()->searchable()
                ->options(fn (Get $get) => self::simpleAccounts($kind($get)))
                ->helperText(fn (Get $get) => __('accounting.simple.for_hint.'.$kind($get))),
            Select::make('money')->label(fn (Get $get) => __($kind($get) === 'transfer' ? 'accounting.simple.from' : 'accounting.simple.money'))->required()
                ->options($money->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                ->default($money->firstWhere('money', 'bank')->id ?? $money->first()?->id),
            Select::make('cost_center')->searchable()->label(__('accounting.cost_center'))->visible(fn (Get $get) => Accounting::costCenters() && $kind($get) !== 'transfer')
                ->options(fn () => CostCenter::options())->placeholder(__('accounting.cost_centers.default_placeholder')),
            BookingDate::make('date', __('accounting.date'))->required()->default(LocalTime::today()),
            TextInput::make('text')->label(__('accounting.text'))->required()->maxLength(250)->placeholder(__('accounting.simple.text_placeholder')),
            TextInput::make('receipt')->label(__('accounting.receipt'))->maxLength(120),
            FileUpload::make('receipt_path')->label(__('accounting.receipt_file'))->disk('local')->directory('receipts')->visibility('private')->preventFilePathTampering()
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/heic'])->maxSize(10240),
        ];
    }

    /**
     * What a simple booking can be for: the active income or expense accounts – not the ones Kasmin keeps itself
     * (discounts, depreciation, allocations …); for a transfer the bank and cash accounts.
     *
     * @return array<int, string>
     */
    public static function simpleAccounts(string $kind): array
    {
        $query = $kind === 'transfer' ? Account::query()->whereNotNull('money')
            : Account::query()->where('type', $kind === 'income' ? 'income' : 'expense')
                ->where(fn ($query) => $query->whereNull('system_key')->orWhereNotIn('system_key', LineChanges::FIXED_ACCOUNTS));

        return $query->where('active', true)->orderBy('sort')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();
    }

    /**
     * The booking itself of a simple booking: date, text, receipt.
     *
     * @param  array<mixed>  $data
     * @return array{date: string, text: string, receipt: string|null, receipt_path: string|null}
     */
    public static function simpleEntry(array $data): array
    {
        $text = fn (string $key): ?string => is_string($data[$key] ?? null) && $data[$key] !== '' ? $data[$key] : null;

        return ['date' => $text('date') ?? LocalTime::today()->toDateString(), 'text' => $text('text') ?? '', 'receipt' => $text('receipt'), 'receipt_path' => $text('receipt_path')];
    }

    /**
     * The two lines of a simple booking: income – the money account in the debit, the income account in the credit;
     * expense – the other way round; transfer – the money account it goes to in the debit, the one it comes from in the
     * credit. The cost centre belongs to the income or expense line; without one Journal::post() takes the one of its rules.
     *
     * @param  array<mixed>  $data
     * @return list<array{account: int, debit?: int, credit?: int, cost_center?: int|null}>
     *
     * @throws AccountingException for an account that does not fit or an amount of nothing
     */
    public static function simpleLines(array $data): array
    {
        $kind = $data['kind'] ?? null;
        if (! is_string($kind) || ! in_array($kind, self::SIMPLE_KINDS, true)) {
            throw AccountingException::because('simple_kind');
        }
        $cents = Chart::int($data['amount'] ?? null);
        $account = Chart::int($data['account'] ?? null);
        $money = Chart::int(Account::query()->whereKey(Chart::int($data['money'] ?? null))->whereNotNull('money')->value('id'));
        if ($cents <= 0 || $money === 0 || $money === $account || ! array_key_exists($account, self::simpleAccounts($kind))) {
            throw AccountingException::because('simple_invalid');
        }
        $center = $kind !== 'transfer' && filled($data['cost_center'] ?? null) ? Chart::int($data['cost_center']) : null;
        $other = ['account' => $account, 'cost_center' => $center];
        $cash = ['account' => $money];

        return $kind === 'income'
            ? [$cash + ['debit' => $cents], $other + ['credit' => $cents]]
            : [$other + ['debit' => $cents], $cash + ['credit' => $cents]];
    }

    /**
     * The form of a typed-in booking with several lines, debit and credit.
     *
     * @return list<Component|Field>
     */
    public static function entrySchema(): array
    {
        // Not "Unclear payments": Kasmin keeps it from the payments; not the deferrals of deposits: Kasmin keeps them (0.33).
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
                    ->options(fn () => CostCenter::options())
                    ->placeholder(__('accounting.cost_centers.default_placeholder'))->live(),
                // The event of the line (0.33): only events of the cost centre chosen; empty cost centre: the one of the event.
                Select::make('event')->label(__('accounting.event'))->visible($isResult)->searchable()
                    ->options(fn ($get) => AccountingFields::events(filled($get('cost_center')) ? (int) $get('cost_center') : null))
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('accounting.event_hint')),
                Select::make('fund')->searchable()->label(__('accounting.fund'))->visible(fn ($get) => Accounting::funds() && $isFund($get))
                    ->options(fn () => Fund::query()->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all()),
                PersonPicker::make('person_id')->label(__('accounting.reports.person'))->visible($isPersonal)->fullAccessIn(['finance']),
                Select::make('supplier_id')->label(__('accounting.suppliers.singular'))->visible($isPerSupplier)->searchable()
                    ->options(fn () => Organisation::query()->suppliers()->orderBy('name')->pluck('name', 'id')->all()),
                // Instead of a person: an organisation of the address book on its receivables and credits.
                Select::make('organisation_id')->label(__('organisations.singular'))->visible($isPerOrganisation)->searchable()
                    ->options(fn () => Organisation::query()->customers()->orderBy('name')->pluck('name', 'id')->all()),
                TextInput::make('text')->label(__('accounting.line_text'))->maxLength(250)->columnSpan(['md' => 2]),
            ]),
            Text::make(__('accounting.entry_hint')),
        ];
    }

    public static function table(Table $table): Table
    {
        // The central list of the bookings – who booked what on which accounts, where it comes from, with links to the
        // ledgers and the documents; columns to choose, search, sort, export and print.
        return $table->defaultSort('number', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['lines.account', 'acquiredAsset', 'reversal'])
                ->with(['source' => fn (Relation $source) => $source instanceof MorphTo ? $source->morphWith([SupplierPayment::class => ['invoice']]) : $source])
                ->withSum('lines as total_cents', 'debit_cents'))
            ->recordAction('lines')
            ->columns([
                ExportableColumn::make('origin')->label(__('bookings.origin'))->state(fn (JournalEntry $record) => Origins::of($record))->html()
                    // The name read out is the text of the tooltip – "Open invoice R-2027-0012", not only "Invoice".
                    ->formatStateUsing(fn (string $state, JournalEntry $record) => new HtmlString(\Filament\Support\generate_icon_html(Origins::ICONS[$state] ?? 'heroicon-o-question-mark-circle', size: IconSize::Medium)?->toHtml()
                        .'<span class="sr-only">'.e(BookingLinks::document($record)['label'] ?? Origins::label($state)).'</span>'))
                    ->url(fn (JournalEntry $record) => BookingLinks::document($record)['url'] ?? null)
                    ->tooltip(fn (JournalEntry $record) => BookingLinks::document($record)['label'] ?? Origins::label(Origins::of($record)))
                    ->exportUsing(fn (JournalEntry $record) => Origins::label(Origins::of($record)))->toggleable(),
                TextColumn::make('number')->label(__('accounting.number_short'))->sortable()->toggleable(),
                TextColumn::make('date')->label(__('accounting.date'))->date()->sortable()->toggleable(),
                // Room for the text: the actions of a row are icons with their name as tooltip.
                TextColumn::make('text')->label(__('accounting.text'))->wrap()->extraCellAttributes(['class' => 'min-w-48'])
                    ->searchable(query: fn (Builder $query, string $search) => self::search($query, $search)),
                TextColumn::make('receipt')->label(__('accounting.receipt'))->placeholder('–')->sortable()->toggleable(),
                TextColumn::make('total_cents')->label(__('bookings.amount'))->alignEnd()->sortable()->toggleable()
                    ->formatStateUsing(fn ($state) => Money::format(is_numeric($state) ? (int) $state : 0)),
                self::sideColumn('debit'),
                self::sideColumn('credit'),
                TextColumn::make('kind')->label(__('accounting.kind'))->badge()->formatStateUsing(fn (string $state) => __('accounting.kinds.'.$state))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])->filters([
                // The booking period chosen at the top of the menu (ActivePeriod); a booking of another period is still found by its link.
                SelectFilter::make('in_period')->searchable()->label(__('accounting.period'))->options(fn () => Period::query()->latest('starts_on')->pluck('name', 'id')->all())
                    ->default(fn () => ActivePeriod::get()?->id)->excludeWhenResolvingRecord()
                    ->query(fn (Builder $query, array $data) => ($p = Period::query()->whereKey((int) ($data['value'] ?? 0))->first()) !== null ? $query->whereBetween('date', [$p->starts_on->toDateString(), $p->ends_on->toDateString()]) : $query),
                SelectFilter::make('origin')->label(__('bookings.origin'))->options(fn () => Origins::options())
                    ->query(fn (Builder $query, array $data) => is_string($data['value'] ?? null) && $data['value'] !== '' ? Origins::filter($query, $data['value']) : $query),
                SelectFilter::make('kind')->label(__('accounting.kind'))->options(__('accounting.kinds')),
                SelectFilter::make('for_event')->label(__('accounting.event'))->options(fn () => AccountingFields::bookedEvents())->searchable()
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('lines', fn ($l) => $l->where('event_id', (int) $data['value'])) : $query),
                SelectFilter::make('on_account')->searchable()->label(__('accounting.account'))->options(fn () => Account::query()->orderBy('sort')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('lines', fn ($l) => $l->where('account_id', $data['value'])) : $query),
                SelectFilter::make('on_cost_center')->searchable()->label(__('accounting.cost_center'))->visible(fn () => Accounting::costCenters())
                    ->options(fn () => CostCenter::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('lines', fn ($l) => $l->where('cost_center_id', $data['value'])) : $query),
            ])->toolbarActions([self::bulkEdit()])->recordActions([
                Action::make('lines')->label(__('accounting.show'))->iconButton()->icon('heroicon-o-eye')->color('gray')->modalSubmitAction(false)
                    ->modalContent(fn (JournalEntry $record) => new HtmlString(view('filament.accounting.entry', ['entry' => $record->load('lines.account', 'lines.costCenter', 'lines.fund', 'lines.person', 'lines.supplier', 'lines.organisation', 'lines.event', 'lines.deferredAccount'),
                        'by' => Person::query()->find($record->created_by_id)])->render())),
                // Auditors too: the receipt belongs to the booking (the view is logged).
                Action::make('receipt')->label(__('statements.receipt.show'))->iconButton()->icon('heroicon-o-paper-clip')->color('gray')
                    ->visible(fn (JournalEntry $record) => $record->receipt_path !== null)
                    ->url(fn (JournalEntry $record) => route('admin.journal-entries.receipt', $record->id))->openUrlInNewTab(),
                Action::make('reverse')->label(__('accounting.reverse'))->iconButton()->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->modalDescription(__('accounting.reverse_hint'))->modalSubmitActionLabel(__('accounting.reverse'))
                    ->visible(fn (JournalEntry $record) => self::canCreate() && Journal::reversible($record))
                    // The day of the booking while its period is open, else today.
                    ->fillForm(fn (JournalEntry $record) => ['date' => (Period::of($record->date)?->isClosed() === false ? $record->date : LocalTime::today())->toDateString()])
                    ->schema([BookingDate::make('date', __('accounting.date'))->required()])
                    ->action(fn (JournalEntry $record, array $data) => CostCenterResource::attempt(fn () => app(Journal::class)->reverse($record, null, $data['date'] ?? null))),
            ]);
    }

    /**
     * "Change several" for bookings (since 0.66): the cost centre and an account of the income and expense lines, through
     * LineChanges with its rules and a reason that stays at every booking. Amount, date, text and the money side never change.
     */
    private static function bulkEdit(): BulkAction
    {
        $result = fn (): array => Account::query()->whereIn('type', ['income', 'expense'])->where(fn (Builder $q) => $q->whereNull('system_key')->orWhereNotIn('system_key', LineChanges::FIXED_ACCOUNTS))
            ->orderBy('sort')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();
        $id = fn (array $data, string $key): ?int => is_numeric($data[$key] ?? null) ? (int) $data[$key] : null;
        $change = fn (array $data, array $keys): array => [
            'cost_center' => in_array('cost_center', $keys, true) ? $id($data, 'cost_center') : null,
            'account_from' => in_array('account', $keys, true) ? $id($data, 'account_from') : null,
            'account_to' => in_array('account', $keys, true) ? $id($data, 'account_to') : null,
        ];
        $title = fn (mixed $entry): string => __('accounting.number_short').' '.($entry instanceof JournalEntry ? $entry->number : (is_int($entry) ? $entry : ''));
        $numbers = function (array $refused) use ($title): array {
            $out = [];
            foreach ($refused as $reason => $list) {
                $out[(string) $reason] = is_array($list) ? array_values(array_map(fn (mixed $number): string => $title($number), $list)) : [];
            }

            return $out;
        };

        return BulkEdit::make([
            BulkProperty::make('cost_center', __('accounting.cost_center'))->allowed(fn () => self::canCreate() && Accounting::costCenters())
                ->fields(fn (\Closure $on) => [Select::make('cost_center')->label(__('accounting.cost_center'))->hiddenLabel()->searchable()->required($on)->options(fn () => CostCenter::options())]),
            BulkProperty::make('account', __('accounting.line_changes.account'))->allowed(fn () => self::canCreate())
                ->fields(fn (\Closure $on) => [
                    Select::make('account_from')->label(__('accounting.line_changes.replace'))->searchable()->required($on)->live()->options($result),
                    Select::make('account_to')->label(__('accounting.line_changes.by'))->searchable()->required($on)
                        ->options(fn (Get $get) => ($from = Account::query()->whereKey(is_numeric($get('account_from')) ? (int) $get('account_from') : 0)->first()) === null ? [] : array_filter($result(),
                            fn (string $label, int $id) => $id !== $from->id && Account::query()->whereKey($id)->where('type', $from->type)->where('active', true)->exists(), ARRAY_FILTER_USE_BOTH)),
                ]),
        ], $title, extra: [TextInput::make('reason')->label(__('accounting.line_changes.reason'))->helperText(__('accounting.line_changes.reason_hint'))->required()->maxLength(250)],
            footer: __('accounting.line_changes.footer'), max: LineChanges::MAX,
            preview: function (Collection $records, array $data, array $keys) use ($change, $numbers): array {
                $result = self::checked($change($data, $keys)) ?? app(LineChanges::class)->preview($records->filter(fn (mixed $r) => $r instanceof JournalEntry), $change($data, $keys));

                return ['ok' => count($result['ok']), 'refused' => $numbers($result['refused'])];
            },
            apply: function (Collection $records, array $data, array $keys) use ($change, $numbers): array {
                $by = Auth::user();
                if (! $by instanceof Person) {
                    throw new Halt;
                }
                $result = CostCenterResource::attempt(fn () => app(LineChanges::class)->apply(array_values(array_filter($records->map(fn (mixed $r) => $r instanceof JournalEntry ? $r->id : null)->all(), is_int(...))), $change($data, $keys), is_string($data['reason'] ?? null) ? $data['reason'] : '', $by))
                    ?? throw new Halt;

                return ['changed' => $result['changed'], 'refused' => $numbers($result['refused'])];
            });
    }

    /**
     * A change that is not possible at all (e.g. an account replaced by one of another type), as the preview says it.
     *
     * @param  array{cost_center: int|null, account_from: int|null, account_to: int|null}  $change
     * @return array{ok: list<int>, refused: array<string, list<int>>}|null
     */
    private static function checked(array $change): ?array
    {
        if ($change['cost_center'] === null && ($change['account_from'] === null || $change['account_to'] === null)) {
            return ['ok' => [], 'refused' => []]; // not filled in yet
        }
        try {
            app(LineChanges::class)->check($change);

            return null;
        } catch (AccountingException $e) {
            return ['ok' => [], 'refused' => [$e->getMessage() => []]];
        }
    }

    /**
     * The accounts on one side of a booking: one account as a link to its ledger; several as "several (3)", unfolded
     * with a click into the accounts with their amounts. The export has the names, separated by commas.
     */
    private static function sideColumn(string $side): ExportableColumn
    {
        $cents = fn (JournalLine $l): int => $side === 'debit' ? $l->debit_cents : $l->credit_cents;
        $lines = fn (JournalEntry $record) => $record->lines->filter(fn (JournalLine $l) => $cents($l) > 0)->values();

        // Not a click on the row (its details): the links and the list to unfold are the content of the cell.
        return ExportableColumn::make($side.'_accounts')->label(__('bookings.'.$side.'_accounts'))->html()->toggleable()->disabledClick()
            ->state(fn (JournalEntry $record) => $lines($record)->count())
            ->formatStateUsing(function (JournalEntry $record) use ($lines, $cents) {
                $link = fn (JournalLine $l) => $l->account !== null && ($url = BookingLinks::ledger($l->account, $record->date)) !== null
                    ? '<a href="'.e($url).'" class="underline decoration-gray-400 underline-offset-2 hover:decoration-current" title="'.e(__('bookings.ledger_of', ['account' => $l->account->label()])).'">'.e($l->account->label()).'</a>'
                    : e($l->account?->label() ?? '–');
                $mine = $lines($record);
                $only = $mine->count() === 1 ? $mine->first() : null;
                if ($only !== null) {
                    return new HtmlString($link($only));
                }
                $items = $mine->map(fn (JournalLine $l) => '<li class="flex justify-between gap-3"><span>'.$link($l).'</span><span class="whitespace-nowrap tabular-nums">'
                    .e(Money::format($cents($l))).'</span></li>')->implode('');

                return new HtmlString('<details data-several><summary class="cursor-pointer" title="'.e(__('bookings.several_hint')).'">'
                    .e(__('bookings.several', ['count' => $mine->count()])).'</summary><ul class="mt-1 space-y-0.5">'.$items.'</ul></details>');
            })
            ->exportUsing(fn (JournalEntry $record) => $lines($record)->map(fn (JournalLine $l) => $l->account?->label())->filter()->unique()->implode(', '));
    }

    /**
     * The search of the list: in the text, the receipt number, the number of the booking, the texts of its lines and the names (and
     * numbers) of its accounts.
     *
     * @param  Builder<JournalEntry>  $query
     * @return Builder<JournalEntry>
     */
    private static function search(Builder $query, string $search): Builder
    {
        $like = '%'.$search.'%';

        return $query->where(fn (Builder $q) => $q->where('text', 'like', $like)->orWhere('receipt', 'like', $like)
            ->when(ctype_digit($search), fn (Builder $n) => $n->orWhere('number', (int) $search))
            // The accounts found first (a handful), not a search in the accounts for every line of every booking.
            ->orWhereHas('lines', fn (Builder $l) => $l->where('text', 'like', $like)
                ->orWhereIn('account_id', Account::query()->select('id')->where(fn (Builder $a) => $a->where('name', 'like', $like)->orWhere('number', 'like', $like)))));
    }

    public static function getPages(): array
    {
        return ['index' => ManageJournalEntries::route('/')];
    }
}
