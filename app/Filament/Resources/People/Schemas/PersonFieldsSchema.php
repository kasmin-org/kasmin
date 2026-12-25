<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\FieldChoice;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Fields\Choices;
use App\Support\People\PersonFields;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use WeakMap;

/**
 * The own fields of people on the person page: a section "More details" and one per section of fields (0.43)
 * in the view; in the form each input at its place among the fixed fields (PersonForm). Only the fields the user
 * may see and that are for the person; the fields the user may not edit are shown but locked.
 */
class PersonFieldsSchema
{
    /** @return Collection<int, PersonField> */
    private static function visible(): Collection
    {
        $user = auth()->user();

        return app(PersonFields::class)->fields()->filter(fn (PersonField $f) => PersonFields::mayView($user instanceof Person ? $user : null, $f))->values();
    }

    /** @var WeakMap<Person, array<int, mixed>>|null the values of the people shown, read once per page */
    private static ?WeakMap $values = null;

    /**
     * The inputs of the own fields the user may see, each at its place in the order of the page of the fields
     * (PersonForm puts them between the fixed fields, by section). The state is data.person_fields.f<id> – of a choice its id, the texts of choices beside
     * it in t<id>.<id of the choice> –: not part of the person, loaded here and saved by saver() after the person is saved, all at once.
     *
     * @return list<array{field: PersonField, input: Component}>
     */
    public static function inputs(): array
    {
        return array_values(self::visible()->map(function (PersonField $f): array {
            $input = self::input($f, 'person_fields.f'.$f->id)->dehydrated(false)
                ->afterStateHydrated(function (Field $component, ?Person $record) use ($f): void {
                    if ($record !== null && $record->exists) {
                        $value = self::stored($record, $f);
                        $options = array_column(Choices::entries($value), 'option');
                        $component->state($f->takesChoices() ? ($f->isMultiple() ? $options : ($options[0] ?? null)) : $value);
                    }
                });

            $more = match (true) {
                $f->takesChoices() => self::texts($f),
                default => [],
            };

            return ['field' => $f, 'input' => $more !== [] ? Group::make([$input, ...$more]) : $input];
        })->all());
    }

    /** The value of the person in the field as it is stored, read once per page. */
    private static function stored(?Person $record, PersonField $field): mixed
    {
        if ($record === null || ! $record->exists) {
            return null;
        }
        self::$values ??= new WeakMap;
        self::$values[$record] ??= app(PersonFields::class)->values($record);

        return self::$values[$record][$field->id] ?? null;
    }

    /**
     * The texts of the choices that ask for one, each as soon as its choice is chosen.
     *
     * @return list<TextInput>
     */
    private static function texts(PersonField $field): array
    {
        $chosen = fn (Get $get): array => array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, (array) $get('person_fields.f'.$field->id));

        return array_values($field->choices->map(fn (FieldChoice $choice): TextInput => TextInput::make('person_fields.t'.$field->id.'.'.$choice->id)
            ->label($choice->label)->maxLength(Choices::MAX_TEXT)->dehydrated(false)->required($choice->with_text)->disabled(self::locked($field))
            ->visible(fn (Get $get, ?Person $record): bool => in_array($choice->id, $chosen($get), true) && Choices::asksText($choice, self::stored($record, $field)))
            ->afterStateHydrated(function (TextInput $component, ?Person $record) use ($field, $choice): void {
                $entry = collect(Choices::entries(self::stored($record, $field)))->firstWhere('option', $choice->id);
                $component->state($entry['text'] ?? null);
            }))->all());
    }

    private static function locked(PersonField $field): bool
    {
        $user = auth()->user();

        return ! PersonFields::mayEdit($user instanceof Person ? $user : null, $field);
    }

    /** Saves the own fields of the form (after the person is saved, also when it is created), all or none. */
    public static function saver(): Hidden
    {
        $fields = self::visible();

        return Hidden::make('person_fields_saver')->dehydrated(false)->visible($fields->isNotEmpty())
            ->saveRelationshipsUsing(function (Get $get, Set $set, Person $record) use ($fields): void {
                self::save($record, (array) $get('person_fields'), $fields);
            });
    }

    private static function input(PersonField $field, string $name): Field
    {
        $locked = self::locked($field);
        $input = match ($field->type) {
            'number' => TextInput::make($name)->numeric()->maxValue(PersonFields::MAX_NUMBER)->minValue(-PersonFields::MAX_NUMBER),
            'date' => DatePicker::make($name),
            'choice' => Select::make($name)->multiple($field->isMultiple())->searchable($field->choices->count() > 10)->live()
                ->options(fn (?Person $record): array => Choices::offered($field->choices, self::stored($record, $field))
                    ->mapWithKeys(fn (FieldChoice $c): array => [$c->id => $c->active ? $c->label : (string) __('fields.retired_label', ['choice' => $c->label])])->all()),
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
     * with the button), and a number is not taken away by emptying the field by mistake. A date that fills itself in is only emptied when it was there
     * when the page was opened: else it came with a membership that was added meanwhile, on the same page.
     *
     * @param  array<string, mixed>  $state
     * @param  Collection<int, PersonField>  $fields
     */
    private static function save(Person $person, array $state, Collection $fields): void
    {
        $user = auth()->user();
        $values = [];
        foreach ($fields as $field) {
            if (! PersonFields::mayEdit($user instanceof Person ? $user : null, $field) || ! array_key_exists('f'.$field->id, $state)) {
                continue;
            }
            $value = $state['f'.$field->id];
            if (blank($value) && $field->fillsItself()) {
                continue;
            }
            $values[$field->id] = $field->takesChoices() ? self::answer($field, $value, $state['t'.$field->id] ?? null, $person) : $value;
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

    /**
     * The choices of the form with their texts, for PersonFields::normalise(); a text of a choice that asks for none is left out.
     *
     * @return list<array{option: int, text?: string}>
     */
    private static function answer(PersonField $field, mixed $chosen, mixed $texts, Person $person): array
    {
        $ids = array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, array_filter((array) $chosen, filled(...)));
        $entries = [];
        foreach ($ids as $id) {
            $choice = $field->choices->firstWhere('id', $id);
            $text = is_array($texts) ? ($texts[$id] ?? null) : null;
            $entries[] = ['option' => $id] + ($choice !== null && is_string($text) && Choices::asksText($choice, self::stored($person, $field)) ? ['text' => $text] : []);
        }

        return $entries;
    }

    /**
     * The sections of the view of a person (empty when the user sees no field): "More details" and the sections of the
     * fields, each only with the fields that are for the person.
     *
     * @return list<Section>
     */
    public static function infolist(): array
    {
        $fields = self::visible();
        if ($fields->isEmpty()) {
            return [];
        }
        $values = [];
        $load = function (Person $record) use (&$values): array {
            return $values[$record->id] ??= app(PersonFields::class)->values($record);
        };

        // A field without a value takes no room (the person page names it in one line), a section without any is left out.
        return array_map(fn (array $part) => Section::make($part[0])->columns(3)->collapsible()
            ->visible(fn (Person $record): bool => $part[1]->contains(fn (PersonField $field): bool => self::shown($field, $record, $load)))
            ->schema($part[1]->map(fn (PersonField $field) => self::entry($field, $load))->all()), PersonFields::bySection($fields));
    }

    /**
     * The names of the own fields without a value that the user may see; numbers Kasmin assigns are not filled in by anybody.
     *
     * @return list<string>
     */
    public static function notFilled(Person $person): array
    {
        $values = app(PersonFields::class)->values($person);

        return array_values(self::visible()->filter(fn (PersonField $f) => $f->type !== 'auto_number' && blank(PersonFields::display($f, $values[$f->id] ?? null)))
            ->map(fn (PersonField $f): string => $f->name)->all());
    }

    /** @param  Closure(Person): array<int, mixed>  $load */
    private static function shown(PersonField $field, Person $record, Closure $load): bool
    {
        return filled(PersonFields::display($field, $load($record)[$field->id] ?? null)) || self::assignable($field, $record, $load);
    }

    /** @param  Closure(Person): array<int, mixed>  $load */
    private static function assignable(PersonField $field, Person $record, Closure $load): bool
    {
        $user = auth()->user();

        return $field->type === 'auto_number' && ! isset($load($record)[$field->id]) && $record->getAttribute('anonymised_at') === null
            && PersonFields::mayEdit($user instanceof Person ? $user : null, $field);
    }

    /** @param  Closure(Person): array<int, mixed>  $load */
    private static function entry(PersonField $field, Closure $load): TextEntry
    {
        $entry = TextEntry::make('person_field_'.$field->id)->label($field->name)->placeholder('–')
            ->visible(fn (Person $record): bool => self::shown($field, $record, $load))
            ->state(fn (Person $record) => PersonFields::display($field, $load($record)[$field->id] ?? null) ?: null);
        if ($field->type === 'auto_number') {
            // A hint action, not one after the value: without a number there is no value to stand after.
            $entry->copyable()->hintAction(Action::make('assign_'.$field->id)->icon('heroicon-o-hashtag')->iconButton()->tooltip(__('person_fields.assign_number'))
                ->visible(fn (Person $record): bool => self::assignable($field, $record, $load))
                ->requiresConfirmation()
                ->action(function (Person $record) use ($field): void {
                    $number = app(PersonFields::class)->assignNumber($record, $field);
                    Notification::make()->title(trans_choice('person_fields.assigned', $number === null ? 0 : 1, ['count' => 1, 'number' => (string) $number]))->success()->send();
                }));
        }

        return $entry;
    }
}
