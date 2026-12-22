<?php

namespace App\Filament\Support;

use App\Models\Person;
use App\Models\PersonField;
use App\Support\Auth\Permissions;
use App\Support\Mail\Letters;
use App\Support\People\PeopleChanges;
use App\Support\People\PersonFields;
use Closure;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Auth;

/**
 * "Change several" for the list of people: the window of BulkEdit with the properties and rules of PeopleChanges, which REST
 * and MCP use as well.
 */
final class PeopleBulkEdit
{
    public static function make(): BulkAction
    {
        $why = fn (Person $record): ?string => PeopleChanges::whyNot($record);
        $properties = [
            BulkProperty::make('postal_mail', __('letters.postal_mail'))->allowed(fn () => Letters::used() && Permissions::current('people', 'edit'))
                ->hint(__('letters.postal_mail_hint'))->why($why)
                ->fields(fn (Closure $on) => [Radio::make('postal_mail')->label(__('letters.postal_mail'))->hiddenLabel()->required($on)->boolean()->inline()])
                ->apply(fn (Person $record, array $data) => PeopleChanges::set($record, ['postal_mail' => (bool) $data['postal_mail']])),
        ];
        foreach (PeopleChanges::fields() as $field) {
            $key = 'field_'.$field->id;
            $properties[] = BulkProperty::make($key, $field->name)->why($why)
                ->allowed(fn () => Permissions::current('people', 'edit') && PersonFields::mayEdit(self::user(), $field))
                ->fields(fn (Closure $on) => [self::input($field, $key)->label($field->name)->hiddenLabel()->required($on)])
                ->apply(fn (Person $record, array $data) => PeopleChanges::set($record, ['fields' => [$field->id => $data[$key] ?? null]]));
        }

        return BulkEdit::make($properties, fn (Person $record) => $record->fullName(), max: PeopleChanges::MAX);
    }

    private static function input(PersonField $field, string $key): TextInput|DatePicker|Select
    {
        return match ($field->type) {
            'date' => DatePicker::make($key),
            'number' => TextInput::make($key)->numeric(),
            'choice' => Select::make($key)->multiple($field->isMultiple())
                ->options($field->choices->where('active', true)->sortBy('sort')->mapWithKeys(fn ($c) => [$c->id => $c->label])->all()),
            default => TextInput::make($key)->maxLength(250),
        };
    }

    private static function user(): ?Person
    {
        $user = Auth::user();

        return $user instanceof Person ? $user : null;
    }
}
