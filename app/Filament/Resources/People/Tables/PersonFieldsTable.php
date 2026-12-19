<?php

namespace App\Filament\Resources\People\Tables;

use App\Filament\Resources\PersonFields\PersonFieldResource;
use App\Models\FieldChoice;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\People\PersonFields;
use Filament\Actions\BulkAction;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\QueryBuilder\Constraints\DateConstraint;
use Filament\QueryBuilder\Constraints\NumberConstraint;
use Filament\QueryBuilder\Constraints\SelectConstraint;
use Filament\QueryBuilder\Constraints\TextConstraint;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The own fields of people (V8) in the list of people: a column per field (hidden until chosen under the columns, so
 * they are also in the export, which takes what the table shows), a condition per field in the filter, and a bulk
 * action that gives out automatic numbers. Only the fields the user may see. Kept apart from PeopleTable.
 */
class PersonFieldsTable
{
    /** @var \WeakMap<Person, array<int, mixed>>|null the values of a row, worked out once for all its columns */
    private static ?\WeakMap $values = null;

    public static function apply(Table $table): Table
    {
        $person = auth()->user();
        $person = $person instanceof Person ? $person : null;
        $all = app(PersonFields::class)->fields();
        $fields = $all->filter(fn (PersonField $f) => PersonFields::mayView($person, $f))->values();
        if ($fields->isEmpty()) {
            return $table;
        }
        $byId = $all->keyBy('id');

        // Only values of fields that are for the person (P8): the column of a field for some groups is empty for the others.
        $table->modifyQueryUsing(fn (Builder $query) => $query->with([PersonFields::RELATION => fn (Relation $q) => PersonFieldValue::onlyApplying($q->getQuery())]))
            ->pushColumns($fields->map(fn (PersonField $f) => self::column($f, $byId))->all());

        $filter = $table->getFilters()['queryBuilder'] ?? null;
        if ($filter instanceof QueryBuilder) {
            $filter->constraints([(string) __('person_fields.filter') => $fields->map(fn (PersonField $f) => self::constraint($f))->all()]);
        }

        $numbers = $fields->filter(fn (PersonField $f) => $f->type === 'auto_number' && PersonFields::mayEdit($person, $f));
        $table->pushToolbarActions($numbers->map(fn (PersonField $f) => BulkAction::make('assign_numbers_'.$f->id)->label(__('person_fields.assign_selected', ['field' => $f->name]))
            ->icon('heroicon-o-hashtag')->requiresConfirmation()->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($f): void {
                PersonFieldResource::numbersDone(app(PersonFields::class)->assignInTime($f, array_values(array_map(intval(...), $records->modelKeys()))));
            }))->values()->all());

        return $table;
    }

    /** @param  \Illuminate\Support\Collection<int|string, PersonField>  $byId */
    private static function column(PersonField $field, \Illuminate\Support\Collection $byId): TextColumn
    {
        return TextColumn::make('person_field_'.$field->id)->label($field->name)->toggleable(isToggledHiddenByDefault: true)
            ->state(function (Person $record) use ($field, $byId): ?string {
                self::$values ??= new \WeakMap;
                $values = self::$values[$record] ??= (function () use ($record, $byId): array {
                    $rows = $record->relationLoaded(PersonFields::RELATION) ? $record->getRelation(PersonFields::RELATION) : null;

                    return app(PersonFields::class)->values($record, is_iterable($rows) ? $rows : null, new Collection($byId->all()));
                })();

                return PersonFields::display($field, $values[$field->id] ?? null) ?: null;
            })
            ->sortable(query: function (Builder $query, string $direction) use ($field): void {
                // A choice in the order of the choices (the first one of several), everything else by its value.
                $by = $field->takesChoices() ? 'field_choices.sort' : 'person_field_values.'.$field->column();
                $query->orderBy(
                    PersonFieldValue::query()->select($by)->when($field->takesChoices(), fn (Builder $q) => $q->join('field_choices', 'field_choices.id', '=', 'person_field_values.choice_id'))
                        ->whereColumn('person_field_values.person_id', 'people.id')->where('person_field_values.person_field_id', $field->id)->applying()->orderBy($by)->limit(1),
                    $direction === 'desc' ? 'desc' : 'asc',
                );
            });
    }

    private static function constraint(PersonField $field): Constraint
    {
        $name = 'person_field_'.$field->id;
        $scope = function (Builder $query) use ($field): Builder {
            PersonFieldValue::onlyApplying($query->where('person_field_id', $field->id));

            return $query;
        };
        $choices = fn (): array => $field->choices->mapWithKeys(fn (FieldChoice $c): array => [$c->id => $c->active ? $c->label : (string) __('fields.retired_label', ['choice' => $c->label])])->all();

        return match ($field->type) {
            'number' => NumberConstraint::make($name)->label($field->name)->relationship(PersonFields::RELATION, 'number_value', $scope),
            'date' => DateConstraint::make($name)->label($field->name)->relationship(PersonFields::RELATION, 'date_value', $scope),
            'choice' => SelectConstraint::make($name)->label($field->name)->options($choices())->multiple()->relationship(PersonFields::RELATION, 'choice_id', $scope),
            default => TextConstraint::make($name)->label($field->name)->relationship(PersonFields::RELATION, 'text_value', $scope),
        };
    }
}
