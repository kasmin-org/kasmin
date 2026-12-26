<?php

namespace App\Filament\Resources\People\Schemas;

use App\Filament\Support\CheckOnBlur;
use App\Filament\Support\CountrySelect;
use App\Filament\Support\DateField;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonFieldSection;
use App\Support\Auth\Permissions;
use App\Support\Countries;
use App\Support\Input\EmailWithDomain;
use App\Support\LocalTime;
use App\Support\Mail\Letters;
use App\Support\People\Children;
use App\Support\People\ContactDetails;
use App\Support\People\CoreFields;
use App\Support\People\Memberships;
use App\Support\Places\PlaceFields;
use App\Support\Settings;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The form of a person. The fixed fields (CoreFields) and the own fields in the one order of the page of the
 * fields – first those without a section under "Person", then each section; a fixed field hidden for the administration is
 * left out (its value stays as it is), its name comes from the page of the fields, and "required" counts as set there.
 */
class PersonForm
{
    public static function configure(Schema $schema): Schema
    {
        $items = [];
        foreach (CoreFields::ordered() as $key) {
            if (CoreFields::shownInAdmin($key)) {
                $field = CoreFields::field($key);
                $items[] = ['sort' => $field->sort, 'section' => $field->section_id, 'components' => self::core($key)];
            }
        }
        foreach (PersonFieldsSchema::inputs() as $input) {
            $items[] = ['sort' => $input['field']->sort, 'section' => $input['field']->section_id, 'components' => [$input['input']]];
        }
        usort($items, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);
        $in = fn (?int $section): array => array_merge([], ...array_map(fn (array $i) => $i['components'], array_values(array_filter($items, fn (array $i) => $i['section'] === $section))));

        // Every section over the whole width, like "Notes" – long addresses and hints are not cut off.
        $sections = [Section::make(__('admin.person.section_person'))->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema($in(null))];
        $ids = array_values(array_unique(array_filter(array_map(fn (array $i) => $i['section'], $items), fn (?int $id) => $id !== null)));
        foreach (PersonFieldSection::query()->whereIn('id', $ids)->orderBy('sort')->orderBy('id')->get() as $section) {
            $sections[] = Section::make($section->name)->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema($in($section->id))
                // a section with nothing the person may see is hidden
                ->visible(fn (Section $component) => collect($component->getChildComponents())->contains(fn (mixed $c) => $c instanceof Component && $c->isVisible()));
        }

        return $schema->components([
            ...$sections,
            // Notes of the administration, e.g. a second address or number that the update to one of each removed.
            Section::make(__('admin.person.notes'))->columnSpanFull()->collapsible()->schema([
                Textarea::make('notes')->hiddenLabel()->rows(3)->maxLength(5000)->helperText(__('admin.person.notes_hint')),
            ]),
            PersonFieldsSchema::saver(), // the own fields, saved after the person
            self::membership(), // after the own fields: a member number typed in is there before the membership would give one
        ]);
    }

    /**
     * A new person is usually a new member: the type and the day of joining are enough here. Everything else about memberships – the
     * last day, a second one, the history – is on the page of the person.
     */
    private static function membership(): Section
    {
        return Section::make(__('memberships.singular'))->columnSpanFull()->columns(['default' => 1, 'md' => 2])
            ->visible(fn (string $operation): bool => $operation === 'create' && Permissions::current('people', 'edit') && MembershipType::query()->exists())
            ->schema([
                Select::make('membership_type_id')->label(__('memberships.type'))->placeholder(__('memberships.no_membership'))->searchable()->live()->dehydrated(false)
                    ->options(fn (): array => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $type): array => [$type->id => $type->label()])->all()),
                DatePicker::make('membership_starts_on')->label(__('memberships.joined'))->default(fn (): string => LocalTime::today()->toDateString())->required()->dehydrated(false)
                    ->visible(fn (Get $get): bool => filled($get('membership_type_id'))),
                Hidden::make('membership_saver')->dehydrated(false)->saveRelationshipsUsing(function (Get $get, Person $record): void {
                    $type = is_numeric($get('membership_type_id')) ? MembershipType::query()->find((int) $get('membership_type_id')) : null;
                    if ($type !== null) {
                        Memberships::add($record, $type, is_string($get('membership_starts_on')) ? $get('membership_starts_on') : null);
                    }
                }),
            ]);
    }

    /**
     * The inputs of a fixed field.
     *
     * @return list<Component|Field>
     */
    private static function core(string $key): array
    {
        $inputs = self::inputs($key);
        $help = CoreFields::help($key);
        $first = $inputs[0] ?? null;
        if ($help !== null && $first instanceof Field) {
            $first->belowLabel($help); // the own help text; below the input some fields have a hint of Kasmin
        } elseif ($help !== null && $first !== null) {
            array_unshift($inputs, Text::make($help)->columnSpanFull()); // the address is a group of inputs
        }

        return $inputs;
    }

    /** @return list<Component|Field> */
    private static function inputs(string $key): array
    {
        $label = CoreFields::label($key);
        $required = CoreFields::required($key);
        $locked = fn (?Person $record) => Permissions::administrative($record) && ! Permissions::administrator();

        return match ($key) {
            'first_name' => [TextInput::make('first_name')->label($label)->required()->maxLength(120)],
            'last_name' => [TextInput::make('last_name')->label($label)->required()->maxLength(120)],
            // E-mail address, mobile number, postcode and date of birth are checked when the field is left.
            'birth_date' => [CheckOnBlur::apply(DateField::birthDate('birth_date'))->label($label)->required($required)->maxDate(LocalTime::today())
                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.person.birth_date_hint'))
                // The age as of today, at once while the date is chosen (a date in the future: a hint).
                ->helperText(fn (DatePicker $component, mixed $state) => new HtmlString(view('filament.age-today', ['path' => $component->getStatePath(), 'value' => $state])->render()))],
            'gender' => [Select::make('gender')->label($label)->options(__('admin.genders'))->placeholder('–')->required($required)],
            // One e-mail address and one mobile number, used for the login, information and invoices.
            'email' => [
                CheckOnBlur::apply(TextInput::make('email'))->label($label)->email()->maxLength(254)->required($required)
                    ->formatStateUsing(fn (?Person $record) => $record?->email)
                    ->disabled($locked)
                    ->helperText(Children::text('admin.person.email_hint'))
                    // "By post" follows the address of a new person until it is saved: on without one, off with one.
                    ->live(onBlur: true)->afterStateUpdated(fn (mixed $state, Set $set, string $operation) => $operation === 'create' && Letters::used() ? $set('postal_mail', blank($state)) : null)
                    ->rule(fn (?Person $record) => ContactDetails::emailRule($record))->rule(new EmailWithDomain),
                // Letters instead of mails; suggested for a new person as long as it has no e-mail address.
                Checkbox::make('postal_mail')->label(__('letters.postal_mail'))->helperText(__('letters.postal_mail_hint'))->default(true)->visible(fn (): bool => Letters::used()),
            ],
            'mobile' => [CheckOnBlur::apply(TextInput::make('mobile'))->label($label)->type('tel')->maxLength(ContactDetails::MOBILE_MAX)->required($required)
                ->formatStateUsing(fn (?Person $record) => $record?->mobile)->rules(ContactDetails::mobileRules())
                ->disabled($locked)],
            // Address of the person: a child takes the one of its legal guardian when it is created.
            'address' => [Fieldset::make($label)->columnSpanFull()->columns(['default' => 1, 'md' => 4])->schema([
                TextInput::make('street')->label(__('admin.person.street'))->placeholder(__('admin.person.street_example'))->maxLength(200)->columnSpan(['md' => 2])->required($required),
                CheckOnBlur::apply(TextInput::make('postal_code'))->extraInputAttributes(self::place('code'))->label(__('admin.person.postal_code'))->maxLength(16)->regex('/^[A-Za-z0-9 -]+$/')->required($required),
                TextInput::make('city')->extraInputAttributes(self::place('city'))->label(__('admin.person.city'))->maxLength(120)->required($required),
            ])],
            // A new person gets the country of the organisation as a proposal.
            'country' => [CountrySelect::make('country')->label($label)->required($required)
                ->default(fn () => Countries::valid(is_string($c = Settings::get('organisation_country')) ? $c : null) ? $c : null)],
            default => [],
        };
    }

    /**
     * Postal code and place offer each other, for the country chosen in the same form.
     *
     * @return Closure(Field, ?Person): array<string, string>
     */
    private static function place(string $role): Closure
    {
        return fn (Field $component, ?Person $record): array => PlaceFields::attributes($role, Str::beforeLast((string) $component->getStatePath(), '.').'.country', $record?->country);
    }
}
