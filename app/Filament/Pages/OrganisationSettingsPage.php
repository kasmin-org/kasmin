<?php

namespace App\Filament\Pages;

use App\Filament\Support\CountrySelect;
use App\Filament\Support\InArea;
use App\Filament\Support\OptionalEnd;
use App\Filament\Support\SettingsPage;
use App\Filament\Support\Uploads;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Countries;
use App\Support\Finance\Currency;
use App\Support\Organisation\Logo;
use App\Support\People\Children;
use App\Support\Places\PlaceFields;
use App\Support\Settings;
use BackedEnum;
use Closure;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Settings of the organisation: name, address, logo, footer, colour of the mails, families and how long data is kept.
 */
class OrganisationSettingsPage extends SettingsPage
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $slug = 'settings/organisation';

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.organisation_page');
    }

    public function getTitle(): string
    {
        return __('admin.settings.organisation_page');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && (Permissions::allows($person, 'settings', 'edit'));
    }

    protected static function keys(): array
    {
        return ['organisation_name', 'organisation_address', 'organisation_email', 'organisation_website', 'organisation_country', Currency::SETTING, 'privacy_policy_url', 'organisation_footer', 'logo', 'mail_color',
            'own_event_days', 'min_login_age',
            'retention_health_years', 'retention_mail_years', 'retention_invoice_years', 'audit_ip_days', 'retention_audit_years'];
    }

    protected static function section(): string
    {
        return 'organisation';
    }

    protected function sections(): array
    {
        $hint = fn (string $key) => self::hint($key);
        $never = fn (string $key, string $what, string $unit, int $max, int $proposal) => OptionalEnd::make(
            TextInput::make($key)->numeric()->integer()->minValue(1)->maxValue($max)->suffix(__('admin.optional.'.$unit)),
            __('admin.settings.'.$key), __('admin.settings.'.$what.'_never'), none: '0', proposal: $proposal, hint: $what === 'audit' ? null : $hint($key));

        return [
            Section::make(__('admin.settings.organisation'))->columns(2)->schema([
                TextInput::make('organisation_name')->label(__('admin.settings.name'))->required()->maxLength(70),
                TextInput::make('organisation_email')->label(__('admin.settings.email'))->email(),
                Textarea::make('organisation_address')->extraInputAttributes(fn (): array => PlaceFields::attributes('lines'))->label(__('admin.settings.address'))->rows(3),
                TextInput::make('organisation_website')->label(__('admin.settings.website'))->url(),
                // Proposed as the country of a new person.
                CountrySelect::make('organisation_country')->label(__('admin.settings.country'))->helperText(__('admin.settings.country_hint'))
                    ->live()->afterStateUpdated(fn (?string $state, Set $set) => Currency::whyStays() === null ? $set(Currency::SETTING, Currency::ofCountry(Countries::normalise($state))) : null),
                // One currency for every amount, until the first one is there.
                Select::make(Currency::SETTING)->label(__('finance.currency.label'))->options(__('finance.currency.names'))->required()->selectablePlaceholder(false)
                    ->disabled(fn (): bool => Currency::whyStays() !== null)->helperText(fn (): string => Currency::whyStays() ?? (string) __('finance.currency.hint'))
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if ($value !== Currency::code() && ($why = Currency::whyStays()) !== null) {
                            $fail($why);
                        }
                    }),
                // One logo for the portal, the public forms, the mails and the documents. Only real images (no SVG).
                Uploads::allowStored(FileUpload::make('logo'), fn () => (string) Settings::get(Logo::SETTING))->label(__('admin.settings.logo'))->helperText(__('admin.settings.logo_hint'))
                    ->image()->disk('local')->directory(Logo::DIRECTORY)->visibility('private')->acceptedFileTypes(array_keys(Logo::TYPES))->maxSize(Logo::MAX_KB)
                    ->rule('dimensions:min_width=16,min_height=16')
                    ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::random(32).'.'.(Logo::TYPES[$file->getMimeType()] ?? 'png'))
                    ->columnSpanFull(),
                // Linked at the consent of every public form and the sign-up; missing, the system status warns.
                TextInput::make('privacy_policy_url')->label(__('admin.settings.privacy_policy_url'))->url()->maxLength(500)
                    ->helperText(__('admin.settings.privacy_policy_url_hint'))->columnSpanFull(),
                // One footer for the mails and the documents; what differs on invoices is set in their template.
                Textarea::make('organisation_footer')->label(__('admin.settings.footer'))->rows(3)->maxLength(1000)->columnSpanFull()
                    ->hintIcon(...$hint('footer')),
            ]),
            Section::make(__('admin.settings.mail_layout'))->visible(fn () => Permissions::current('settings', 'edit'))->columns(['md' => 2])->schema([
                ColorPicker::make('mail_color')->label(__('admin.settings.mail_color'))->helperText(__('admin.settings.mail_color_hint'))->regex('/^#[0-9a-fA-F]{6}$/')->required(),
            ]),
            Section::make(fn () => __(Children::used() ? 'admin.settings.families' : 'admin.settings.own_events'))->visible(fn () => Permissions::current('settings', 'edit'))->columns(2)->schema([
                TextInput::make('min_login_age')->label(__('admin.settings.min_login_age'))->visible(fn () => Children::used())->numeric()->minValue(6)->maxValue(18)->required(),
                TextInput::make('own_event_days')->label(__('admin.settings.own_event_days'))->numeric()->minValue(0)->maxValue(3650)->required()->hintIcon(...$hint('own_event_days')),
            ]),
            Section::make(__('admin.settings.retention'))->visible(fn () => Permissions::current('settings', 'edit'))->columns(2)->schema([
                TextInput::make('retention_health_years')->label(__('admin.settings.retention_health_years'))->numeric()->minValue(1)->maxValue(30)->required(),
                TextInput::make('retention_invoice_years')->label(__('admin.settings.retention_invoice_years'))->numeric()->minValue(1)->maxValue(30)->required(),
                // "0 = never" as a tick of its own: the number stands only where something is deleted or shortened.
                $never('retention_mail_years', 'mail', 'years', 30, 5),
                $never('audit_ip_days', 'ip', 'days', 3650, 30),
                $never('retention_audit_years', 'audit', 'years', 50, 10),
            ]),
        ];
    }

    protected function filling(array &$data): void
    {
        $data[Logo::SETTING] = Logo::path();
        $data['organisation_name'] ??= config('app.name');
    }

    protected function storing(string $key, mixed $value): mixed
    {
        if ($key === Logo::SETTING) {
            // A replaced or removed logo is deleted (the setting is written by persist() afterwards, the same value).
            $path = is_string($value) && $value !== '' ? $value : null;
            Logo::replace($path);

            return $path;
        }
        if ($key === Currency::SETTING && is_string($value)) {
            Currency::set($value, self::section()); // refused when an amount came in meanwhile; with the old and the new value in the audit log

            return Currency::code();
        }

        return $value;
    }
}
