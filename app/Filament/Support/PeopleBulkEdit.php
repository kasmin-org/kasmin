<?php

namespace App\Filament\Support;

use App\Models\Person;
use App\Models\PersonField;
use App\Support\Auth\Permissions;
use App\Support\Mail\Letters;
use App\Support\People\PersonFields;
use Closure;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Auth;

/**
 * "Change several" for the list of people (since 0.66): "by post" and the own fields of the kinds text, number, date and
 * choice that the user may edit. Never unique fields, automatic numbers or fields of another area than people (e.g.
 * health): a value shared by many is wrong there, or the data is confidential.
 */
final class PeopleBulkEdit
{
    /** Own fields check more per person: fewer at once. */
    public const int MAX = 200;

    public static function make(): BulkAction
    {
        $anonymised = fn (Person $record): ?string => $record->getAttribute('anonymised_at') !== null ? (string) __('admin.bulk_edit.anonymised') : null;
        $properties = [
            BulkProperty::make('postal_mail', __('letters.postal_mail'))->allowed(fn () => Letters::used() && Permissions::current('people', 'edit'))
                ->hint(__('letters.postal_mail_hint'))->why($anonymised)
                ->fields(fn (Closure $on) => [Radio::make('postal_mail')->label(__('letters.postal_mail'))->hiddenLabel()->required($on)->boolean()->inline()])
                ->apply(function (Person $record, array $data): void {
                    $record->postal_mail = (bool) $data['postal_mail'];
                    $record->save();
                }),
        ];
        foreach (self::fields() as $field) {
            $key = 'field_'.$field->id;
            $properties[] = BulkProperty::make($key, $field->name)->why($anonymised)
                ->allowed(fn () => Permissions::current('people', 'edit') && PersonFields::mayEdit(self::user(), $field))
                ->fields(fn (Closure $on) => [self::input($field, $key)->label($field->name)->hiddenLabel()->required($on)])
                ->apply(function (Person $record, array $data) use ($field, $key): void {
                    app(PersonFields::class)->setMany($record, [$field->id => $data[$key] ?? null]);
                });
        }

        return BulkEdit::make($properties, fn (Person $record) => $record->fullName(), max: self::MAX);
    }

    /** @return list<PersonField> */
    private static function fields(): array
    {
        return array_values(PersonField::query()->where('active', true)->whereIn('type', ['text', 'number', 'date', 'choice'])
            ->where('view_area', 'people')->where('edit_area', 'people')->with('choices')->orderBy('sort')->orderBy('name')->get()
            ->reject(fn (PersonField $f) => $f->isUnique())->all());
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
