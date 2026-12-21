<?php

namespace App\Filament\Pages;

use App\Filament\Resources\DocumentTemplates\DocumentTemplateResource;
use App\Filament\Support\InArea;
use App\Filament\Support\SettingsPage;
use App\Filament\Support\Switches\InstantSwitch;
use App\Models\DocumentTemplate;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Documents\DocumentTemplates;
use App\Support\Finance\Iban;
use App\Support\Mail\Letters;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/**
 * Settings of the invoices: at the top the switches that take effect at once (numbers per year – a switch with
 * the number format as its value – and the paid invoice attached to the confirmation); below them bank account for invoices
 * and the EPC QR code, numbering, due dates, reminders and fees, and which template prints what.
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
            // A switch with a value – numbers per year need a format with {year}; the dialog proposes one.
            'invoice_number_per_year' => InstantSwitch::make('invoice_number_per_year', fn () => Settings::bool('invoice_number_per_year'), function (bool $on, array $values): void {
                if ($on) {
                    $format = trim((string) ($values['invoice_number_format'] ?? ''));
                    if (! self::validFormat($format, true)) {
                        throw new RuntimeException((string) __('admin.settings.number_format_invalid'));
                    }
                    if ($format !== Settings::get('invoice_number_format')) {
                        Settings::set('invoice_number_format', $format);
                        Audit::record('settings.updated', null, null, ['section' => 'invoices']);
                    }
                }
                Settings::setSwitch('invoice_number_per_year', $on, 'invoices');
            })->values(
                fn () => [TextInput::make('invoice_number_format')->label(__('admin.settings.number_format'))->helperText(__('admin.settings.number_format_hint'))->required()
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if (! self::validFormat((string) $value, true)) {
                            $fail(__('admin.settings.number_format_invalid'));
                        }
                    })],
                fn () => ['invoice_number_format' => self::yearlyProposal((string) Settings::get('invoice_number_format'))],
                fn () => __('switches.invoices.format', ['format' => (string) Settings::get('invoice_number_format')]),
                __('switches.invoices.per_year_off'),
            ),
            'invoice_attach_paid' => InstantSwitch::make('invoice_attach_paid', fn () => Settings::bool('invoice_attach_paid'), fn (bool $on) => Settings::setSwitch('invoice_attach_paid', $on, 'invoices')),
        ];
    }

    /** Whether a number format has {number} – and {year} with numbers per year. */
    public static function validFormat(string $format, bool $perYear): bool
    {
        return str_contains($format, '{number}') && (! $perYear || str_contains($format, '{year}'));
    }

    /** The format proposed when numbers per year are switched on: the current one, with {year} in front if it has none. */
    public static function yearlyProposal(string $format): string
    {
        $format = trim($format) !== '' ? trim($format) : '{number}';

        return str_contains($format, '{year}') ? $format : '{year}-'.$format;
    }

    protected function sections(): array
    {
        $hint = fn (string $key) => self::hint($key);

        return [
            $this->switchesSection([
                Toggle::make('invoice_number_per_year')->label(__('admin.settings.number_per_year'))->helperText(__('admin.settings.number_per_year_hint')),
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
                    // Numbers per year as stored – the switch is saved at once, not with this section (the browser cannot choose).
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if (! self::validFormat((string) $value, Settings::bool('invoice_number_per_year'))) {
                            $fail(__('admin.settings.number_format_invalid'));
                        }
                    })->hintIcon(...$hint('number_format')),
                TextInput::make('invoice_next_number')->label(__('admin.settings.next_number'))->numeric()->minValue(1)->required()->hintIcon(...$hint('next_number')),
                TextInput::make('invoice_due_days')->label(__('admin.settings.due_days'))->numeric()->minValue(0)->required(),
                TextInput::make('invoice_reminder_days_before')->label(__('admin.settings.reminder_before'))->numeric()->minValue(0)->hintIcon(...$hint('reminder_before')),
                TextInput::make('invoice_overdue_days')->label(__('admin.settings.overdue_days'))->regex('/^\s*\d+(\s*,\s*\d+)*\s*$/')->hintIcon(...$hint('overdue_days')),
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

    /** Whether there is more than one invoice template; only then can membership fees, events, reminders and credit notes print with another one. */
    private function severalInvoiceTemplates(): bool
    {
        return once(fn (): bool => DocumentTemplate::query()->where('kind', 'invoice')->count() > 1);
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
