<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Filament\Support\SettingsPage;
use App\Filament\Support\Uploads;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Countries;
use App\Support\Finance\Currency;
use App\Support\Language;
use App\Support\Mail\MailImages;
use App\Support\Organisation\PublicLogo;
use App\Support\People\Children;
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
 * Settings of the organisation (part of S01): name, address, legal footer, look of the mails, families and how long data is kept.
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
        return ['organisation_name', 'organisation_address', 'organisation_email', 'organisation_website', 'organisation_country', Currency::SETTING, 'privacy_policy_url', 'organisation_legal_footer', 'public_logo', 'mail_logo', 'mail_color', 'mail_footer',
            'own_event_days', 'min_login_age', 'guardian_until_age', 'own_registrations', 'gender_note_female', 'gender_note_male', 'gender_note_diverse',
            'retention_safety_years', 'retention_mail_years', 'retention_invoice_years', 'audit_ip_days', 'retention_audit_years'];
    }

    protected static function section(): string
    {
        return 'organisation';
    }

    protected function sections(): array
    {
        $hint = fn (string $key) => self::hint($key);

        return [
            Section::make(__('admin.settings.organisation'))->columns(2)->schema([
                TextInput::make('organisation_name')->label(__('admin.settings.name'))->required()->maxLength(70),
                TextInput::make('organisation_email')->label(__('admin.settings.email'))->email(),
                Textarea::make('organisation_address')->label(__('admin.settings.address'))->rows(3),
                TextInput::make('organisation_website')->label(__('admin.settings.website'))->url(),
                // G6: proposed as the country of a new person.
                Select::make('organisation_country')->label(__('admin.settings.country'))->searchable()->placeholder('–')->helperText(__('admin.settings.country_hint'))
                    ->options(fn () => Countries::options())->rule(Countries::rule())->dehydrateStateUsing(fn (?string $state) => Countries::normalise($state))
                    ->live()->afterStateUpdated(fn (?string $state, Set $set) => Currency::whyStays() === null ? $set(Currency::SETTING, Currency::ofCountry(Countries::normalise($state))) : null),
                // N11 (F37): one currency for every amount, until the first one is there.
                Select::make(Currency::SETTING)->label(__('finance.currency.label'))->options(__('finance.currency.names'))->required()->selectablePlaceholder(false)
                    ->disabled(fn (): bool => Currency::whyStays() !== null)->helperText(fn (): string => Currency::whyStays() ?? (string) __('finance.currency.hint'))
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if ($value !== Currency::code() && ($why = Currency::whyStays()) !== null) {
                            $fail($why);
                        }
                    }),
                // 247B: the public logo, next to the name in the head of the portal and of the public forms. Only real images (no SVG).
                Uploads::allowStored(FileUpload::make('public_logo'), fn () => (string) Settings::get('public_logo'))->label(__('admin.settings.public_logo'))->helperText(__('admin.settings.public_logo_hint'))
                    ->image()->disk('local')->directory(PublicLogo::DIRECTORY)->visibility('private')->acceptedFileTypes(array_keys(PublicLogo::TYPES))->maxSize(PublicLogo::MAX_KB)
                    ->rule('dimensions:min_width=16,min_height=16')
                    ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::random(32).'.'.(PublicLogo::TYPES[$file->getMimeType()] ?? 'png'))
                    ->columnSpanFull(),
                // G38: linked at the consent of every public form and the sign-up; missing, the system status warns.
                TextInput::make('privacy_policy_url')->label(__('admin.settings.privacy_policy_url'))->url()->maxLength(500)
                    ->helperText(__('admin.settings.privacy_policy_url_hint'))->columnSpanFull(),
                Textarea::make('organisation_legal_footer')->label(__('admin.settings.legal_footer'))->rows(3)->columnSpanFull()
                    ->hintIcon(...$hint('legal_footer')),
            ]),
            Section::make(__('admin.settings.mail_layout'))->visible(fn () => Permissions::current('settings', 'edit'))->columns(['md' => 2])->schema([
                // A setting has no record: besides a new upload only the logo saved (security review of the uploads, 12/2026).
                Uploads::allowStored(FileUpload::make('mail_logo'), fn () => (string) Settings::get('mail_logo'))->label(__('admin.settings.mail_logo'))->disk('local')->directory(MailImages::DIRECTORY)->visibility('private')->acceptedFileTypes(MailImages::TYPES)->maxSize(1024)
                    ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::random(32).'.'.($file->getMimeType() === 'image/png' ? 'png' : ($file->getMimeType() === 'image/gif' ? 'gif' : 'jpg'))),
                ColorPicker::make('mail_color')->label(__('admin.settings.mail_color'))->helperText(__('admin.settings.mail_color_hint'))->regex('/^#[0-9a-fA-F]{6}$/')->required(),
                Textarea::make('mail_footer')->label(__('admin.settings.mail_footer'))->rows(3)->maxLength(1000)->columnSpanFull()->hintIcon(...$hint('mail_footer')),
            ]),
            Section::make(fn () => __(Children::used() ? 'admin.settings.families' : 'admin.settings.own_events'))->visible(fn () => Permissions::current('settings', 'edit'))->columns(2)->schema([
                TextInput::make('min_login_age')->label(__('admin.settings.min_login_age'))->visible(fn () => Children::used())->numeric()->minValue(6)->maxValue(18)->required(),
                TextInput::make('guardian_until_age')->label(__('admin.settings.guardian_until_age'))->visible(fn () => Children::used())->numeric()->minValue(14)->maxValue(25)->required(),
                TextInput::make('own_event_days')->label(__('admin.settings.own_event_days'))->numeric()->minValue(0)->maxValue(3650)->required()->hintIcon(...$hint('own_event_days')),
                Select::make('own_registrations')->visible(fn () => Children::used())->label(__('admin.settings.own_registrations'))->options(__('admin.settings.own_registrations_options'))->required()->hintIcon(...$hint('own_registrations')),
                Textarea::make('gender_note_female')->visible(fn () => Children::used())->label(__('admin.settings.gender_note', ['gender' => __('admin.genders.female')]))->rows(2)->maxLength(1000)->columnSpanFull()->hintIcon(...$hint('gender_note')),
                Textarea::make('gender_note_male')->visible(fn () => Children::used())->label(__('admin.settings.gender_note', ['gender' => __('admin.genders.male')]))->rows(2)->maxLength(1000)->columnSpanFull()->hintIcon(...$hint('gender_note')),
                Textarea::make('gender_note_diverse')->visible(fn () => Children::used())->label(__('admin.settings.gender_note', ['gender' => __('admin.genders.diverse')]))->rows(3)->maxLength(1000)->columnSpanFull()->hintIcon(...$hint('gender_note')),
            ]),
            Section::make(__('admin.settings.retention'))->visible(fn () => Permissions::current('settings', 'edit'))->columns(2)->schema([
                TextInput::make('retention_safety_years')->label(__('admin.settings.retention_safety_years'))->numeric()->minValue(1)->maxValue(30)->required(),
                TextInput::make('retention_mail_years')->label(__('admin.settings.retention_mail_years'))->numeric()->minValue(0)->maxValue(30)->required()->hintIcon(...$hint('retention_mail_years')),
                TextInput::make('retention_invoice_years')->label(__('admin.settings.retention_invoice_years'))->numeric()->minValue(1)->maxValue(30)->required(),
                TextInput::make('audit_ip_days')->label(__('admin.settings.audit_ip_days'))->numeric()->minValue(0)->maxValue(3650)->required()->hintIcon(...$hint('audit_ip_days')),
                TextInput::make('retention_audit_years')->label(__('admin.settings.retention_audit_years'))->numeric()->minValue(0)->maxValue(50)->required()->hintIcon(...$hint('retention_audit_years')),
            ]),
        ];
    }

    protected function filling(array &$data): void
    {
        $data['mail_logo'] = Settings::get('mail_logo') ?: null;
        $data['public_logo'] = PublicLogo::path();
        $data['gender_note_diverse'] ??= __('portal.gender_note_diverse');
        $data['organisation_name'] ??= config('app.name');
    }

    protected function storing(string $key, mixed $value): mixed
    {
        if ($key === PublicLogo::SETTING) {
            // 247B: a replaced or removed logo is deleted (the setting is written by persist() afterwards, the same value).
            $path = is_string($value) && $value !== '' ? $value : null;
            PublicLogo::replace($path);

            return $path;
        }
        if ($key === Currency::SETTING && is_string($value)) {
            Currency::set($value, self::section()); // refused when an amount came in meanwhile; with the old and the new value in the audit log

            return Currency::code();
        }
        if (str_starts_with($key, 'gender_note_')) {
            // The unchanged standard text stays "not set", so it keeps following the language of the reader.
            return $key === 'gender_note_diverse' && trim((string) $value) === __('portal.gender_note_diverse') ? null : trim((string) $value);
        }

        return $value;
    }
}
