<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\User;
use App\Support\People\PersonFields;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The own fields of people (V8) on the person page: a section "More details" in the view and in the form, with only
 * the fields the user may see; the fields the user may not edit are shown but locked. Kept apart from PersonForm and
 * PersonInfolist, which only append the section.
 */
class PersonFieldsSchema
{
    /** @return Collection<int, PersonField> */
    private static function visible(): Collection
    {
        $user = auth()->user();

        return app(PersonFields::class)->fields()->filter(fn (PersonField $f) => PersonFields::mayView($user instanceof User ? $user : null, $f))->values();
    }

    public static function form(): Section
    {
        $fields = self::visible();

        return Section::make(__('person_fields.section'))->visible($fields->isNotEmpty())->schema([
            Group::make()->statePath('person_fields')->columns(2)->schema($fields->map(fn (PersonField $f) => self::input($f))->all())
                // Not part of the person: loaded and saved here, after the person is saved (also when it is created).
                ->dehydrated(false)
                ->loadStateFromRelationshipsUsing(function (Group $component, ?Person $record) use ($fields): void {
                    if ($record !== null) {
                        $values = app(PersonFields::class)->values($record);
                        $component->state($fields->mapWithKeys(fn (PersonField $f) => ['f'.$f->id => $values[$f->id] ?? null])->all());
                    }
                })
                ->saveRelationshipsUsing(fn (Group $component, Person $record) => self::save($record, (array) $component->getRawState(), $fields)),
        ]);
    }

    private static function input(PersonField $field): Field
    {
        $user = auth()->user();
        $locked = ! PersonFields::mayEdit($user instanceof User ? $user : null, $field);
        $name = 'f'.$field->id;
        $input = match ($field->type) {
            'number' => TextInput::make($name)->numeric()->maxValue(PersonFields::MAX_NUMBER)->minValue(-PersonFields::MAX_NUMBER),
            'date' => DatePicker::make($name),
            'choice' => Select::make($name)->options(array_combine($field->choiceList(), $field->choiceList())),
            'choices' => Select::make($name)->multiple()->options(array_combine($field->choiceList(), $field->choiceList())),
            'auto_number' => TextInput::make($name)->maxLength(255)->placeholder(fn (?Person $record) => $record === null && $field->auto_assign === 'new' ? __('person_fields.number_empty') : null),
            default => TextInput::make($name)->maxLength(255),
        };

        return $input->label($field->name)->helperText($field->help)->disabled($locked)
            ->required($field->required && ! $locked)
            ->rule(fn (?Person $record) => self::uniqueRule($field, $record));
    }

    private static function uniqueRule(PersonField $field, ?Person $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($field, $record): void {
            if (! $field->isUnique() || ! is_scalar($value) || trim((string) $value) === '') {
                return;
            }
            $taken = PersonFieldValue::query()->where('person_field_id', $field->id)->where('unique_value', mb_strtolower(trim((string) $value)))
                ->when($record !== null, fn ($q) => $q->where('person_id', '!=', $record?->id))->exists();
            if ($taken) {
                $fail((string) __('person_fields.errors.taken'));
            }
        };
    }

    /**
     * Saves what the user may edit. An empty automatic number is left alone: a new person got one already (or gets it
     * with the button), and a number is not taken away by emptying the field by mistake.
     *
     * @param  array<string, mixed>  $state
     * @param  Collection<int, PersonField>  $fields
     */
    private static function save(Person $person, array $state, Collection $fields): void
    {
        $user = auth()->user();
        $values = [];
        foreach ($fields as $field) {
            if (! PersonFields::mayEdit($user instanceof User ? $user : null, $field) || ! array_key_exists('f'.$field->id, $state)) {
                continue;
            }
            $value = $state['f'.$field->id];
            if ($field->type === 'auto_number' && blank($value)) {
                continue;
            }
            $values[$field->id] = $value;
        }
        if ($values === []) {
            return;
        }
        try {
            app(PersonFields::class)->setMany($person, $values);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => ['data.person_fields.f'.substr($key, strlen('values.')) => $messages])->all());
        }
    }

    /** The section of the view of a person, or null when the user sees no field. */
    public static function infolist(): ?Section
    {
        $fields = self::visible();
        if ($fields->isEmpty()) {
            return null;
        }
        $values = null;
        $load = function (Person $record) use (&$values): array {
            return $values ??= app(PersonFields::class)->values($record);
        };

        return Section::make(__('person_fields.section'))->columns(3)->collapsible()->schema($fields->map(function (PersonField $field) use ($load) {
            $entry = TextEntry::make('person_field_'.$field->id)->label($field->name)->placeholder('–')
                ->state(fn (Person $record) => PersonFields::display($field, $load($record)[$field->id] ?? null) ?: null);
            if ($field->type === 'date' && $field->reminder_days !== null) {
                $entry->badge()->color(fn (Person $record) => self::expiry($field, $load($record)[$field->id] ?? null)[0])
                    ->helperText(fn (Person $record) => self::expiry($field, $load($record)[$field->id] ?? null)[1]);
            }
            if ($field->type === 'auto_number') {
                $entry->copyable()->suffixAction(Action::make('assign_'.$field->id)->icon('heroicon-o-hashtag')->tooltip(__('person_fields.assign_number'))
                    ->visible(function (Person $record) use ($field, $load): bool {
                        $user = auth()->user();

                        return ! isset($load($record)[$field->id]) && $record->getAttribute('anonymised_at') === null && PersonFields::mayEdit($user instanceof User ? $user : null, $field);
                    })
                    ->requiresConfirmation()
                    ->action(function (Person $record) use ($field): void {
                        $number = app(PersonFields::class)->assignNumber($record, $field);
                        Notification::make()->title(trans_choice('person_fields.assigned', $number === null ? 0 : 1, ['count' => 1, 'number' => (string) $number]))->success()->send();
                    }));
            }

            return $entry;
        })->all());
    }

    /**
     * Colour and hint of a date with a reminder: red when it has passed, orange within the days of the reminder.
     *
     * @return array{0: string, 1: string|null}
     */
    private static function expiry(PersonField $field, mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return ['gray', null];
        }
        $date = Carbon::parse($value)->startOfDay();
        $today = now()->startOfDay();
        if ($date->lt($today)) {
            return ['danger', (string) __('person_fields.expired')];
        }
        $days = (int) $today->diffInDays($date);

        return $days <= (int) $field->reminder_days ? ['warning', (string) __('person_fields.expires_in', ['days' => $days])] : ['success', null];
    }
}
