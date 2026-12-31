<?php

namespace App\Filament\Support;

use App\Models\EventRole;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\People\PastEvents;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Participations in the list of people: a filter by the number of past events – of one series or all, as a participant or in
 * the team – and a column that counts the same events as the filter. E.g. who took part in the holiday camp at least twice.
 */
final class PastEventColumns
{
    /** Name of the filter, the column and the value of the query. */
    private const string NAME = 'past_events';

    /**
     * The number of past events of the shown people, in the query of the list – only while the column is shown.
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function select(Builder $query, HasTable $livewire): Builder
    {
        if ($livewire->isTableColumnToggledHidden(self::NAME)) {
            return $query;
        }

        return $query->select('people.*')->selectSub(PastEvents::count(...self::which($livewire->getTableFilterState(self::NAME))), self::NAME);
    }

    public static function column(): TextColumn
    {
        return TextColumn::make(self::NAME)->label(__('lists.past_events.label'))->numeric()->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md')
            ->tooltip(fn (HasTable $livewire) => __('lists.past_events.counted').' '.self::counted($livewire->getTableFilterState(self::NAME)))
            ->sortable(query: fn (Builder $query, string $direction, HasTable $livewire) => $query->orderBy(PastEvents::count(...self::which($livewire->getTableFilterState(self::NAME))), $direction === 'desc' ? 'desc' : 'asc'));
    }

    public static function filter(): Filter
    {
        return Filter::make(self::NAME)->label(__('lists.past_events.label'))->schema([
            Select::make('series')->searchable()->label(__('lists.past_events.series'))->placeholder(__('lists.past_events.all_series'))
                ->options(fn () => EventSeries::query()->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('kind')->label(__('lists.past_events.kind'))->placeholder(__('lists.past_events.all_kinds'))->options(__('lists.past_events.kinds')),
            TextInput::make('min')->label(__('lists.past_events.min'))->numeric()->integer()->minValue(0)->maxValue(999),
            TextInput::make('max')->label(__('lists.past_events.max'))->numeric()->integer()->minValue(0)->maxValue(999)->rule(FieldChecks::notBelow('min', __('lists.past_events.min'))),
        ])->query(fn (Builder $query, array $data) => PastEvents::between($query, self::number($data['min'] ?? null), self::number($data['max'] ?? null), ...self::which($data)))
            ->indicateUsing(function (array $data): ?string {
                [$min, $max] = [self::number($data['min'] ?? null), self::number($data['max'] ?? null)];
                if ([$min, $max, ...array_values(self::which($data))] === [null, null, null, null]) {
                    return null;
                }
                $limits = $min !== null ? [(string) __('lists.past_events.at_least', ['count' => $min])] : [];
                if ($max !== null) {
                    $limits[] = (string) __('lists.past_events.at_most', ['count' => $max]);
                }

                return __('lists.past_events.label').' ('.self::counted($data).')'.($limits !== [] ? ': '.implode(', ', $limits) : '');
            });
    }

    /**
     * Which events are counted, in words: "Summer camp, as a participant".
     *
     * @param  array<array-key, mixed>|null  $data  the state of the filter
     */
    private static function counted(?array $data): string
    {
        ['series' => $series, 'kind' => $kind] = self::which($data);
        $name = $series !== null ? EventSeries::query()->whereKey($series)->value('name') : null;

        return (is_string($name) ? $name : (string) __('lists.past_events.all_series')).($kind !== null ? ', '.__('lists.past_events.as.'.$kind) : '');
    }

    /**
     * @param  array<array-key, mixed>|null  $data  the state of the filter
     * @return array{series: int|null, kind: string|null}
     */
    private static function which(?array $data): array
    {
        $kind = $data['kind'] ?? null;

        return ['series' => self::number($data['series'] ?? null), 'kind' => is_string($kind) && in_array($kind, EventRole::KINDS, true) ? $kind : null];
    }

    private static function number(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
