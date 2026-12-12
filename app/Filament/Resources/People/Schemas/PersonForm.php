<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Countries;
use App\Support\LocalTime;
use App\Support\People\ContactDetails;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class PersonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.person.section_person'))->columns(2)->schema([
                TextInput::make('first_name')->label(__('admin.person.first_name'))->required()->maxLength(120),
                TextInput::make('last_name')->label(__('admin.person.last_name'))->required()->maxLength(120),
                DatePicker::make('birth_date')->label(__('admin.person.birth_date'))->maxDate(LocalTime::today())
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.person.birth_date_hint'))
                    // Package 12b: the age as of today, at once while the date is chosen (a date in the future: a hint).
                    ->helperText(fn (DatePicker $component, mixed $state) => new HtmlString(view('filament.age-today', ['path' => $component->getStatePath(), 'value' => $state])->render())),
                Select::make('gender')->label(__('admin.person.gender'))->options(__('admin.genders'))->placeholder('–'),
            ]),
            // Address of the person (R2): a child takes the one of its legal guardian when it is created.
            Section::make(__('admin.person.address'))->columns(4)->schema([
                TextInput::make('street')->label(__('admin.person.street'))->maxLength(200)->columnSpan(2),
                TextInput::make('postal_code')->label(__('admin.person.postal_code'))->maxLength(16)->regex('/^[A-Za-z0-9 -]+$/'),
                TextInput::make('city')->label(__('admin.person.city'))->maxLength(120),
                // N3: only valid ISO codes, searchable by code and name ("AT – Austria"); a stored invalid code stays visible.
                Select::make('country')->label(__('admin.person.country'))->searchable()->placeholder('–')
                    ->options(fn (?Person $record) => Countries::options() + (filled($record?->country) && ! Countries::valid($record->country) ? [$record->country => $record->country] : []))
                    ->rule(fn (?Person $record) => Countries::rule($record?->country))->dehydrateStateUsing(fn (?string $state) => Countries::normalise($state)),
            ]),
            // N3 (200B): one e-mail address and one mobile number, used for the login, information and invoices. Over the
            // full width, one below the other on a phone.
            Section::make(__('admin.person.section_contacts'))->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema([
                TextInput::make('email')->label(__('admin.person.email'))->email()->maxLength(254)
                    ->formatStateUsing(fn (?Person $record) => $record?->email)
                    ->disabled(fn (?Person $record) => Permissions::administrative($record) && ! Permissions::administrator())
                    ->helperText(__('admin.person.email_hint'))
                    // "By post" follows the address of a new person until it is saved: on without one, off with one (V10).
                    ->live(onBlur: true)->afterStateUpdated(fn (mixed $state, Set $set, string $operation) => $operation === 'create' ? $set('postal_mail', blank($state)) : null)
                    ->rule(fn (?Person $record) => ContactDetails::emailRule($record)),
                TextInput::make('mobile')->label(__('admin.person.mobile'))->type('tel')->maxLength(ContactDetails::MOBILE_MAX)
                    ->formatStateUsing(fn (?Person $record) => $record?->mobile)->rules(ContactDetails::mobileRules()) // N7 (215A)
                    ->disabled(fn (?Person $record) => Permissions::administrative($record) && ! Permissions::administrator()),
                // Letters instead of mails (V10); suggested for a new person as long as it has no e-mail address.
                Checkbox::make('postal_mail')->label(__('letters.postal_mail'))->helperText(__('letters.postal_mail_hint'))
                    ->default(true)->columnSpanFull(),
            ]),
            // N3: notes of the administration, e.g. a second address or number that the update to one of each removed.
            Section::make(__('admin.person.notes'))->columnSpanFull()->collapsible()->schema([
                Textarea::make('notes')->hiddenLabel()->rows(3)->maxLength(5000)->helperText(__('admin.person.notes_hint')),
            ]),
            PersonFieldsSchema::form(), // own fields (V8)
        ]);
    }
}
