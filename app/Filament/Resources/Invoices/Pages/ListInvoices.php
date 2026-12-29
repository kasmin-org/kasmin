<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\ArchivedInvoices\ArchivedInvoiceResource;
use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Organisations\OrganisationResource;
use App\Filament\Support\AccountingFields;
use App\Filament\Support\ListTools;
use App\Filament\Support\Money;
use App\Filament\Support\PersonPicker;
use App\Models\Account;
use App\Models\ArchivedInvoice;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\MembershipType;
use App\Models\Organisation;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Api\Amount;
use App\Support\Files\StoredFiles;
use App\Support\Finance\Currency;
use App\Support\Finance\Invoices;
use App\Support\Finance\OpeningInvoices;
use App\Support\Finance\Organisations;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ListInvoices extends ListRecords
{
    use ListTools;

    protected static string $resource = InvoiceResource::class;

    /** Folder of the uploaded PDF of an invoice taken over, deleted once read (the PDF is kept with the invoice). */
    public const UPLOADS = 'imports';

    /**
     * "Take over open invoice": one invoice that is still open in the system used before – apart from the single invoice,
     * because it is no new invoice: it keeps its number, date and due date, is not sent and books no income.
     */
    /**
     * The people a line of an invoice taken over can be for: the paying person and the children it is the legal guardian of.
     *
     * @return array<int, string>
     */
    private static function linePeople(mixed $payer): array
    {
        $person = is_numeric($payer) ? Person::query()->whereNull('anonymised_at')->find((int) $payer) : null;
        if ($person === null) {
            return [];
        }

        return Person::query()->whereKey([$person->id, ...OpeningInvoices::wards($person)])->whereNull('anonymised_at')->orderBy('last_name')->orderBy('first_name')->get()
            ->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName()])->all();
    }

    public static function takeOverAction(): Action
    {
        return Action::make('take_over')->label(__('finance.opening.action'))->modalHeading(__('finance.opening.heading'))->modalDescription(__('finance.opening.hint'))
            ->modalSubmitActionLabel(__('finance.opening.submit'))->icon('heroicon-o-arrow-down-on-square')->color('gray')->visible(fn () => Money::canManage())
            ->schema([
                ToggleButtons::make('recipient')->label(__('organisations.invoice_to'))->inline()->live()->default('person')
                    ->options(['person' => __('organisations.to_person'), 'organisation' => __('organisations.to_organisation')]),
                PersonPicker::make('payer_id')->label(__('finance.recipient'))->fullAccessIn(['finance'])->live()->required(fn (Get $get) => $get('recipient') !== 'organisation')
                    ->visible(fn (Get $get) => $get('recipient') !== 'organisation'),
                Select::make('organisation_id')->label(__('organisations.singular'))->searchable()->required(fn (Get $get) => $get('recipient') === 'organisation')
                    ->visible(fn (Get $get) => $get('recipient') === 'organisation')
                    ->options(fn () => Organisation::query()->where('active', true)->orderByDesc('is_customer')->orderBy('name')->pluck('name', 'id')->all()),
                Grid::make(['md' => 3])->schema([
                    TextInput::make('number')->label(__('finance.opening.number'))->required()->maxLength(60),
                    DatePicker::make('issued_on')->label(__('finance.opening.issued_on'))->required()->maxDate(fn () => LocalTime::today()),
                    DatePicker::make('due_on')->label(__('finance.opening.due_on'))->afterOrEqual('issued_on')->helperText(__('finance.opening.due_on_hint')),
                ]),
                Repeater::make('lines')->label(__('admin.finance.lines'))->minItems(1)->maxItems(50)->columns(['md' => 2])->addActionLabel(__('admin.finance.add_line'))->schema([
                    TextInput::make('description')->label(__('finance.description'))->required()->maxLength(250),
                    TextInput::make('amount')->label(__('finance.amount'))->numeric()->minValue(0.01)->suffix(fn (): string => Currency::symbol())->rule(Amount::rule())->required(),
                    // Whose the line is: the paying person or one of the children it pays for (the fee of a child).
                    Select::make('person_id')->label(__('finance.opening.line_person'))->placeholder('–')
                        ->options(fn (Get $get) => self::linePeople($get('../../payer_id')))
                        ->visible(fn (Get $get) => $get('../../recipient') !== 'organisation')
                        ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('finance.opening.line_person_hint')),
                    Select::make('membership_type_id')->label(__('memberships.type'))->searchable()->live()
                        ->options(fn () => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all())
                        ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('finance.opening.fee_year_hint')),
                    TextInput::make('year')->label(__('finance.opening.fee_year'))->numeric()->integer()->minValue(1900)->maxValue(fn () => LocalTime::today()->year + 1)
                        ->required(fn (Get $get) => filled($get('membership_type_id')))->visible(fn (Get $get) => filled($get('membership_type_id'))),
                    AccountingFields::revenueAccount(__('accounting.fields.line_revenue_hint'))->visible(fn (Get $get) => Accounting::used() && blank($get('membership_type_id'))),
                    AccountingFields::costCenter(__('accounting.fields.line_cost_center_hint')),
                ]),
                TextInput::make('paid')->label(__('finance.opening.paid'))->numeric()->minValue(0)->suffix(fn (): string => Currency::symbol())->rule(Amount::rule())
                    ->helperText(__('finance.opening.paid_hint')),
                FileUpload::make('pdf')->label(__('finance.opening.pdf'))->disk('local')->directory(self::UPLOADS)->maxSize(20480)->acceptedFileTypes(['application/pdf']),
            ])
            ->action(function (array $data, ListInvoices $livewire) {
                $text = fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '';
                $id = fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null;
                $payer = ($data['recipient'] ?? 'person') === 'organisation'
                    ? Organisation::query()->findOrFail($id($data['organisation_id'] ?? null))
                    : Person::query()->whereNull('anonymised_at')->findOrFail($id($data['payer_id'] ?? null));
                $upload = $text($data['pdf'] ?? null);
                abort_unless($upload === '' || StoredFiles::isIn($upload, self::UPLOADS), 422); // only the file uploaded here
                $pdf = $upload !== '' ? Storage::disk('local')->get($upload) : null;
                if ($upload !== '') {
                    StoredFiles::delete($upload, self::UPLOADS);
                }
                $lines = [];
                foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
                    $line = is_array($line) ? $line : [];
                    $type = $id($line['membership_type_id'] ?? null);
                    $lines[] = ['description' => $text($line['description'] ?? null), 'amount_cents' => Money::toCents($line['amount'] ?? null),
                        'person_id' => $payer instanceof Person && in_array($id($line['person_id'] ?? null), [$payer->id, ...OpeningInvoices::wards($payer)], true) ? $id($line['person_id']) : null,
                        'membership_type_id' => $type, 'year' => $type !== null ? $id($line['year'] ?? null) : null,
                        'revenue_account_id' => $id($line['revenue_account_id'] ?? null), 'cost_center_id' => $id($line['cost_center_id'] ?? null)];
                }
                $due = $text($data['due_on'] ?? null);
                try {
                    $invoice = app(OpeningInvoices::class)->takeOver($payer, [
                        'number' => $text($data['number'] ?? null), 'issued_on' => $text($data['issued_on'] ?? null), 'due_on' => $due !== '' ? $due : null,
                        'paid_cents' => filled($data['paid'] ?? null) ? Money::toCents($data['paid']) : 0, 'lines' => $lines,
                    ], $pdf);
                } catch (ValidationException $e) {
                    $first = collect($e->errors())->flatten()->first();
                    Notification::make()->title(is_string($first) ? $first : '')->danger()->send();

                    throw new Halt;
                }
                Notification::make()->title(__('finance.opening.done', ['number' => $invoice->number]))->success()->send();
                $livewire->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
            });
    }

    protected function getHeaderActions(): array
    {
        return [...$this->listTools(),
            // While the archive is empty it has no tab; this is the way to the first import.
            Action::make('archive')->label(__('finance.archive.first_import'))->icon('heroicon-o-archive-box-arrow-down')->color('gray')
                ->url(fn (): string => ArchivedInvoiceResource::getUrl('index', ['action' => 'import']))->visible(fn (): bool => Money::canManage() && ! ArchivedInvoice::any()),
            // A single invoice: a draft, checked and issued like all others.
            Action::make('single')->label(__('admin.finance.single_invoice'))->modalSubmitActionLabel(__('admin.do.draft'))->icon('heroicon-o-plus')->color('gray')->visible(fn () => Money::canManage())
                ->schema([
                    // A person, or an organisation of the address book: a firm, an organiser, a municipality.
                    ToggleButtons::make('recipient')->label(__('organisations.invoice_to'))->inline()->live()->default('person')
                        ->options(['person' => __('organisations.to_person'), 'organisation' => __('organisations.to_organisation')]),
                    PersonPicker::make('payer_id')->label(__('finance.recipient'))->fullAccessIn(['finance'])->required(fn (Get $get) => $get('recipient') !== 'organisation')
                        ->visible(fn (Get $get) => $get('recipient') !== 'organisation'),
                    Select::make('organisation_id')->label(__('organisations.singular'))->searchable()->required(fn (Get $get) => $get('recipient') === 'organisation')
                        ->visible(fn (Get $get) => $get('recipient') === 'organisation')
                        ->options(fn () => Organisation::query()->where('active', true)->orderByDesc('is_customer')->orderBy('name')->pluck('name', 'id')->all())
                        ->createOptionForm(OrganisationResource::fields(null, 'customer'))
                        ->createOptionUsing(fn (array $data) => CostCenterResource::attempt(fn () => app(Organisations::class)->create(OrganisationResource::values($data)))?->id),
                    Repeater::make('lines')->label(__('admin.finance.lines'))->minItems(1)->columns(['md' => 2])->addActionLabel(__('admin.finance.add_line'))->schema([
                        TextInput::make('description')->label(__('finance.description'))->required()->maxLength(250),
                        TextInput::make('amount')->label(__('finance.amount'))->numeric()->minValue(0.01)->suffix(fn (): string => Currency::symbol())->rule(Amount::rule())->required(),
                        // What the line is booked on, suggested; empty means the same.
                        AccountingFields::revenueAccount(__('accounting.fields.line_revenue_hint'))
                            ->default(fn () => Account::query()->where('system_key', 'other_income')->value('id')),
                        AccountingFields::costCenter(__('accounting.fields.line_cost_center_hint'))
                            ->default(fn () => CostCenter::default()->id),
                    ]),
                ])
                ->action(function (array $data) {
                    $lines = array_map(fn (array $l) => ['description' => (string) $l['description'], 'amount_cents' => Money::toCents($l['amount']),
                        'revenue_account_id' => filled($l['revenue_account_id'] ?? null) ? (int) $l['revenue_account_id'] : null,
                        'cost_center_id' => filled($l['cost_center_id'] ?? null) ? (int) $l['cost_center_id'] : null], array_values((array) $data['lines']));
                    $payer = ($data['recipient'] ?? 'person') === 'organisation'
                        ? Organisation::query()->findOrFail((int) $data['organisation_id'])
                        : Person::query()->whereNull('anonymised_at')->findOrFail((int) $data['payer_id']);
                    try {
                        $invoice = app(Invoices::class)->single($payer, $lines);
                    } catch (RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        throw new Halt;
                    }
                    $this->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
                }),
            // An invoice still open in the system used before: its old number and days, no mail, no income (OpeningInvoices).
            self::takeOverAction(),
            // Invoice run: drafts per paying person for one instalment; review, then "issue and send".
            Action::make('run')->label(__('admin.finance.invoice_run'))->modalSubmitActionLabel(__('admin.do.drafts'))->icon('heroicon-o-document-duplicate')
                ->visible(fn () => Money::canManage())
                ->modalDescription(__('admin.finance.invoice_run_hint'))
                ->schema([
                    Select::make('event_id')->searchable()->label(__('finance.event'))->required()->live()
                        ->options(fn () => Event::query()->whereHas('installments')->latest('starts_at')->pluck('title', 'id')->all()),
                    Select::make('installment_id')->label(__('admin.finance.installment'))->required()
                        ->options(fn (Get $get) => EventInstallment::query()->where('event_id', (int) $get('event_id'))->orderBy('sort')->get()
                            ->mapWithKeys(fn (EventInstallment $i) => [$i->id => $i->labelText()])->all()),
                ])
                ->action(function (array $data) {
                    $event = Event::query()->with('roles', 'installments')->findOrFail((int) $data['event_id']);
                    $installment = EventInstallment::query()->where('event_id', $event->id)->findOrFail((int) $data['installment_id']);
                    $count = app(Invoices::class)->draftRun($event, $installment);
                    Notification::make()->title(__('admin.finance.run_done', ['count' => $count]))->success()->send();
                }),
        ];
    }
}
