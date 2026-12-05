<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Person;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class PersonForm
{
    /**
     * "By post" follows the e-mail addresses of a new person until it is saved: on without one, off with one (V10). The
     * page of an existing person never changes it by itself. By the operation of the form, not by $record: inside the list of
     * contacts, $record is the contact (an existing one gave a TypeError, a new one on the page of a person counted as "new").
     */
    private static function suggestPost(mixed $contacts, Set $set, string $operation, string $path = ''): void
    {
        if ($operation !== 'create') {
            return;
        }
        $hasEmail = collect(is_array($contacts) ? $contacts : [])->contains(fn ($row) => is_array($row) && ($row['type'] ?? null) === 'email' && filled($row['value'] ?? null));
        $set($path.'postal_mail', ! $hasEmail);
    }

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
                TextInput::make('country')->label(__('admin.person.country'))->length(2)->alpha()->dehydrateStateUsing(fn (?string $state) => filled($state) ? mb_strtoupper($state) : null),
            ]),
            Section::make(__('admin.person.section_contacts'))->schema([
                Repeater::make('contactPoints')->relationship()->disabled(fn (?Person $record) => Permissions::administrative($record) && ! Permissions::administrator())->label('')->columns(3)->defaultItems(0)
                    ->live()->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::suggestPost($get('contactPoints'), $set, $operation))
                    ->addActionLabel(__('admin.person.add_contact'))
                    // A confirmed login address cannot be taken away here; the person changes it in the portal with a confirmation (as
                    // in the API). Only while the login is locked, administrators may (e.g. the mailbox was taken over, V17).
                    ->rule(fn (?Person $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                        $purposes = [];
                        foreach (is_array($value) ? $value : [] as $row) {
                            if (is_array($row)) {
                                $purposes[mb_strtolower(trim((string) ($row['value'] ?? '')))] = (array) ($row['purposes'] ?? []);
                            }
                        }
                        $locked = $record?->login_locked_at !== null && Permissions::administrator();
                        foreach ($record !== null && ! $locked ? Logins::confirmedAddresses($record) : [] as $login) {
                            if (! in_array('login', $purposes[$login] ?? [], true)) {
                                $fail(__('admin.person.login_address_needed', ['address' => $login]));
                            }
                        }
                    })
                    ->schema([
                        Select::make('type')->label(__('admin.person.contact_type'))->options(['email' => __('admin.person.email'), 'phone' => __('admin.person.phone')])->required()->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::suggestPost($get('../../contactPoints'), $set, $operation, '../../')),
                        TextInput::make('value')->label(__('admin.person.contact_value'))->required()->maxLength(254)->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set, string $operation) => self::suggestPost($get('../../contactPoints'), $set, $operation, '../../'))
                            // A phone number as everywhere else (portal, forms, import, REST): any text up to 40 characters, e.g. "(02133) 40421".
                            ->email(fn ($get) => $get('type') === 'email')->rule(fn ($get) => $get('type') === 'phone' ? 'max:40' : null),
                        Select::make('purposes')->label(__('admin.person.purposes'))->multiple()->options(__('admin.purposes'))
                            ->default(['login', 'information', 'invoices'])->helperText(__('admin.person.purposes_hint')),
                        Toggle::make('is_primary')->label(__('admin.person.primary')),
                    ]),
                // Letters instead of mails (V10); suggested for a new person as long as it has no e-mail address.
                Toggle::make('postal_mail')->label(__('letters.postal_mail'))->helperText(__('letters.postal_mail_hint'))
                    ->default(true),
            ]),
            PersonFieldsSchema::form(), // own fields (V8)
        ]);
    }
}
