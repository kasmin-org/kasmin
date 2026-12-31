<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Automations\AutomationResource;
use App\Filament\Resources\DocumentTemplates\DocumentTemplateResource;
use App\Filament\Support\InArea;
use App\Filament\Support\OptionalEnd;
use App\Filament\Support\SettingsPage;
use App\Filament\Support\Switches\InstantSwitch;
use App\Models\Automation;
use App\Models\DocumentTemplate;
use App\Models\Person;
use App\Support\Accounting\Chart;
use App\Support\Auth\Permissions;
use App\Support\Documents\DocumentTemplates;
use App\Support\Finance\Iban;
use App\Support\Finance\Invoices;
use App\Support\Mail\Letters;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/**
 * Settings of the invoices: at the top the switches that take effect at once (numbers per year – a switch with
 * the number format as its value – and the paid invoice attached to the confirmation); below them bank account for invoices
 * and the EPC QR code, numbering, due dates, reminders (with the state of the automation that sends them), and which template prints what.
 */
class InvoiceSettingsPage extends SettingsPage
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyEuro;

    protected static ?string $slug = 'settings/invoices';

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.invoices_page');
    }

    public function getTitle(): string
    {
        return __('admin.settings.invoices_page');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && (Permissions::allows($person, 'finance', 'edit') || Permissions::allows($person, 'settings', 'edit'));
    }

    protected static function keys(): array
    {
        return ['organisation_iban', 'organisation_bic', 'organisation_bank', 'invoice_number_format', 'invoice_next_number', 'invoice_due_days',
            'invoice_reminder_days_before', 'invoice_overdue_days',
            ...array_map(DocumentTemplates::setting(...), array_keys(DocumentTemplates::PURPOSES))];
    }

    protected static function section(): string
    {
        return 'invoices';
    }

    protected function instantSwitches(): array
    {
        return [
            'invoice_attach_paid' => InstantSwitch::make('invoice_attach_paid', fn () => Settings::bool('invoice_attach_paid'), fn (bool $on) => Settings::setSwitch('invoice_attach_paid', $on, 'invoices')),
        ];
    }

    /** Whether a number format has {number}; with {year} in it the numbers start anew every year. */
    public static function validFormat(string $format): bool
    {
        return Invoices::validNumberFormat($format);
    }

    protected function sections(): array
    {
        $hint = fn (string $key) => self::hint($key);

        return [
            $this->switchesSection([
                Toggle::make('invoice_attach_paid')->label(__('admin.settings.attach_paid')),
            ]),
            Section::make(__('admin.settings.bank'))->columns(3)->schema([
                TextInput::make('organisation_iban')->label('IBAN')->maxLength(42)
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if ($value !== null && $value !== '' && ! self::validIban((string) $value)) {
                            $fail(__('admin.settings.iban_invalid'));
                        }
                    }),
                TextInput::make('organisation_bic')->label('BIC')->maxLength(11)->hintIcon(...$hint('bic')),
                TextInput::make('organisation_bank')->label(__('admin.settings.bank_name')),
            ]),
            Section::make(__('admin.settings.invoices'))->columns(3)->schema([
                TextInput::make('invoice_number_format')->label(__('admin.settings.number_format'))->required()
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if (! self::validFormat((string) $value)) {
                            $fail(__('admin.settings.number_format_invalid'));
                        }
                    })->hintIcon(...$hint('number_format')),
                TextInput::make('invoice_next_number')->label(__('admin.settings.next_number'))->numeric()->minValue(1)->required()->hintIcon(...$hint('next_number')),
                TextInput::make('invoice_due_days')->label(__('admin.settings.due_days'))->numeric()->minValue(0)->required(),
                // Without the automation the two fields below do nothing: its state stands above them.
                Text::make(fn () => self::remindersBy())->color(fn (): string => self::remindersAutomation()?->active === true ? 'gray' : 'danger')->columnSpanFull(),
                OptionalEnd::make(TextInput::make('invoice_reminder_days_before')->numeric()->integer()->minValue(1)->maxValue(365)->suffix(__('admin.settings.days_before_due')),
                    __('admin.settings.reminder_before'), __('admin.settings.no_reminder_before'), none: '0', proposal: 3, hint: $hint('reminder_before')),
                OptionalEnd::make(TextInput::make('invoice_overdue_days')->regex('/^\s*\d+(\s*,\s*\d+)*\s*$/')->suffix(__('admin.settings.days_after_due'))
                    ->rule(fn () => self::noZero(...)),
                    __('admin.settings.overdue_days'), __('admin.settings.no_overdue'), none: '', proposal: '7,21',
                    isSet: fn (mixed $value): bool => array_filter(explode(',', is_scalar($value) ? (string) $value : ''), fn (string $day): bool => (int) $day > 0) !== [], hint: $hint('overdue_days')),
            ]),
            // Which template prints what; an empty field uses the template of the invoices.
            Section::make(Letters::text('documents.settings.section'))->id('templates')->description(Letters::text('documents.settings.description'))->columns(['md' => 2])
                ->headerActions([Action::make('edit_templates')->label(__('documents.settings.edit_link'))->link()->url(fn () => DocumentTemplateResource::getUrl())])
                ->schema(array_map(fn (string $purpose) => Select::make(DocumentTemplates::setting($purpose))->label(__('documents.purposes.'.$purpose))
                    ->options(fn () => DocumentTemplate::query()->where('kind', DocumentTemplates::PURPOSES[$purpose])->orderBy('name')->pluck('name', 'id')->all())
                    ->required(in_array($purpose, ['invoice', 'letter'], true))->placeholder(__('documents.settings.same_as_invoices'))
                    ->helperText(__('documents.settings.hints.'.$purpose))
                    ->visible(fn (): bool => in_array(DocumentTemplates::PURPOSES[$purpose], DocumentTemplates::kinds(), true)
                        // With one invoice template every purpose prints with it: only invoices and letters are asked.
                        && (in_array($purpose, ['invoice', 'letter'], true) || $this->severalInvoiceTemplates())), array_keys(DocumentTemplates::PURPOSES))),
        ];
    }

    /** Day 0 would send nothing: no reminder is what the tick is for. */
    private static function noZero(string $attribute, mixed $value, \Closure $fail): void
    {
        $days = array_map(trim(...), explode(',', is_scalar($value) ? (string) $value : ''));
        if (array_filter($days, fn (string $day): bool => ctype_digit($day) && (int) $day === 0) !== []) {
            $fail(__('admin.settings.overdue_zero'));
        }
    }

    private static function remindersAutomation(): ?Automation
    {
        return Automation::query()->where('action', 'payment_reminders')->orderByDesc('active')->orderBy('id')->first();
    }

    /** What sends the reminders – the automation with its state and the way to it. */
    private static function remindersBy(): HtmlString
    {
        $automation = self::remindersAutomation();
        $state = $automation?->active === true ? $automation->mode : 'off';
        $text = e(__('admin.settings.reminders_by.'.$state, ['name' => $automation?->label() ?? __('automations.actions.payment_reminders')]));
        if (! AutomationResource::canAccess()) {
            return new HtmlString($text);
        }
        $url = $automation !== null && AutomationResource::canEdit($automation) ? AutomationResource::getUrl('edit', ['record' => $automation]) : AutomationResource::getUrl();

        return new HtmlString($text.' <a href="'.e($url).'" class="underline">'.e(__('admin.settings.reminders_by.link')).'</a>');
    }

    /** Whether there is more than one invoice template; only then can membership fees, events, reminders and credit notes print with another one. */
    private function severalInvoiceTemplates(): bool
    {
        return once(fn (): bool => DocumentTemplate::query()->where('kind', 'invoice')->count() > 1);
    }

    /**
     * With {year} in the format the field "Next number" is the next number of the current year, which counts on its own.
     *
     * @param  array<string, mixed>  $data
     */
    protected function filling(array &$data): void
    {
        if (Invoices::perYear()) {
            $data['invoice_next_number'] = (string) Invoices::nextNumber();
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function persist(array $data): void
    {
        $format = $data['invoice_number_format'] ?? Settings::get('invoice_number_format');
        if (array_key_exists('invoice_next_number', $data) && is_string($format) && str_contains($format, '{year}')) {
            // Only a number changed on this page: an invoice issued meanwhile has moved the range on, saving another field keeps it.
            $loaded = $this->savedData['invoice_next_number'] ?? null;
            if (Chart::int($data['invoice_next_number']) !== Chart::int($loaded)) {
                Invoices::setNextNumber(Chart::int($data['invoice_next_number']), $format);
            }
            unset($data['invoice_next_number']); // the range over the years stays as it is
        }
        parent::persist($data);
    }

    protected function storing(string $key, mixed $value): mixed
    {
        return in_array($key, ['organisation_iban', 'organisation_bic'], true) ? strtoupper(str_replace(' ', '', is_string($value) ? $value : '')) : $value;
    }

    public static function validIban(string $iban): bool
    {
        return Iban::valid($iban);
    }
}
