<?php

namespace App\Filament\Support;

use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use App\Support\People\Memberships;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Memberships in the list of people (V2): type, first and last day as columns, a filter by type and state on a day, and the
 * bulk action "End membership on …". Kept apart from PeopleTable, which only hooks these in.
 */
final class MembershipColumns
{
    /**
     * The memberships of the shown people, in one query.
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function eagerLoad(Builder $query): Builder
    {
        return $query->with('memberships.type');
    }

    /**
     * The membership a row shows: the running one (the earliest begun of several), else the one that begins next, else the
     * last ended one.
     */
    public static function shown(Person $person): ?Membership
    {
        $all = $person->memberships->sortBy(fn (Membership $m) => $m->getAttribute('starts_on')?->toDateString());

        return $all->first(fn (Membership $m) => Memberships::status($m) === 'running')
            ?? $all->first(fn (Membership $m) => Memberships::status($m) === 'future')
            ?? $all->sortByDesc(fn (Membership $m) => $m->getAttribute('ends_on')?->toDateString())->first();
    }

    /** @return list<TextColumn> */
    public static function columns(): array
    {
        return [
            TextColumn::make('membership_type')->label(__('memberships.column_type'))->toggleable()->placeholder('–')
                ->state(fn (Person $record) => self::label($record))->badge()->wrap() // G32: a long type wraps (on a phone also by the theme)
                ->color(fn (Person $record) => ($m = self::shown($record)) === null ? 'gray' : match (Memberships::status($m)) {
                    'running' => 'success', 'future' => 'info', default => 'gray',
                }),
            // G32: since and until only on request (and never on a phone); the badge says whether it runs.
            TextColumn::make('membership_since')->label(__('memberships.column_since'))->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md')->date()->placeholder('–')
                ->state(fn (Person $record) => self::shown($record)?->getAttribute('starts_on')?->toDateString()),
            TextColumn::make('membership_until')->label(__('memberships.column_until'))->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md')->date()->placeholder('–')
                ->state(fn (Person $record) => self::shown($record)?->getAttribute('ends_on')?->toDateString()),
        ];
    }

    private static function label(Person $person): ?string
    {
        $m = self::shown($person);
        if ($m === null) {
            return NewsletterColumns::only($person) ? (string) __('newsletter.states.only') : null; // N11
        }
        $status = Memberships::status($m);

        return $m->type?->label().($status !== 'running' ? ' ('.__('memberships.statuses.'.$status).')' : '');
    }

    /** Filter: membership of a type (or any, or of all types for a year or for the duration of an event), running, ended, beginning later or none, on a day (default today). */
    public static function filter(): Filter
    {
        return Filter::make('membership_state')->label(__('memberships.filter'))->schema([
            Select::make('type')->searchable()->label(__('memberships.type'))->placeholder(__('memberships.all_types'))
                ->options(fn () => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all()),
            Select::make('state')->label(__('memberships.filter_state'))->placeholder(__('filament-tables::table.filters.select.placeholder'))->options(__('memberships.filter_states')),
            DatePicker::make('on')->label(__('memberships.filter_on'))->helperText(__('memberships.filter_on_hint')),
            // Members for the duration of an event can be left out (V3).
            Select::make('validity')->label(__('event_memberships.filter_validity'))->placeholder(__('memberships.all_types'))->options(__('event_memberships.filter_durations')),
        ])->query(fn (Builder $query, array $data) => self::apply($query, $data))
            ->indicateUsing(fn (array $data) => filled($data['state'] ?? null) ? __('memberships.filter').': '.__('memberships.filter_states.'.$data['state'])
                .(filled($data['type'] ?? null) ? ' · '.MembershipType::query()->find((int) $data['type'])?->label() : '')
                .(filled($data['validity'] ?? null) ? ' · '.__('event_memberships.filter_durations.'.$data['validity']) : '')
                .(filled($data['on'] ?? null) ? ' · '.Carbon::parse((string) $data['on'])->isoFormat('L') : '') : null);
    }

    /**
     * @param  Builder<Person>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<Person>
     */
    public static function apply(Builder $query, array $data): Builder
    {
        $state = $data['state'] ?? null;
        if (! is_string($state) || $state === '') {
            return $query;
        }
        $day = filled($data['on'] ?? null) ? Carbon::parse((string) $data['on'])->toDateString() : LocalTime::today()->toDateString();
        $type = filled($data['type'] ?? null) ? (int) $data['type'] : null;
        $validity = in_array($data['validity'] ?? null, MembershipType::VALIDITIES, true) ? $data['validity'] : null;
        $ofType = fn ($q) => ($type !== null ? $q->where('membership_type_id', $type) : $q)->when($validity !== null, fn ($q) => $q->whereHas('type', fn ($t) => $t->where('validity', $validity)));
        $running = fn ($q) => $ofType($q)->whereDate('starts_on', '<=', $day)->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day));

        return match ($state) {
            'running' => $query->whereHas('memberships', $running),
            'future' => $query->whereHas('memberships', fn ($q) => $ofType($q)->whereDate('starts_on', '>', $day)),
            // Ended: had one, and none runs on the day.
            'ended' => $query->whereHas('memberships', fn ($q) => $ofType($q)->whereNotNull('ends_on')->whereDate('ends_on', '<', $day))->whereDoesntHave('memberships', $running),
            'none' => $query->whereDoesntHave('memberships', $running),
            default => $query,
        };
    }

    /** Up to this many selected people are named in the dialog (G4). */
    private const int NAMED = 5;

    /** @param  Collection<int, Model>  $records */
    private static function names(Collection $records): string
    {
        return $records->take(self::NAMED)->map(fn (Model $p) => $p instanceof Person ? $p->fullName() : '')->filter()->implode(', ');
    }

    /** "End membership on …" for the selected people (people: edit). */
    public static function endAction(): BulkAction
    {
        return BulkAction::make('end_membership')->label(__('memberships.bulk_end'))->icon('heroicon-o-stop-circle')->color('warning')
            ->visible(fn () => Permissions::current('people', 'edit'))->requiresConfirmation()
            // G4: the dialog names how many people (and, for a few, who) and the button what it does.
            ->modalHeading(fn (Collection $records) => trans_choice('memberships.bulk_end_heading', $records->count(), ['count' => $records->count(), 'name' => self::names($records)]))
            ->modalDescription(fn (Collection $records) => trim(($records->count() > 1 && $records->count() <= self::NAMED ? __('memberships.bulk_end_names', ['names' => self::names($records)]).' ' : '').__('memberships.bulk_end_hint')))
            ->modalSubmitActionLabel(fn (Collection $records) => trans_choice('memberships.bulk_end_submit', $records->count(), ['count' => $records->count()]))
            ->schema([
                DatePicker::make('ends_on')->label(__('memberships.ends_on'))->required()->default(LocalTime::today()),
                Select::make('type')->searchable()->label(__('memberships.type'))->placeholder(__('memberships.all_types'))
                    ->options(fn () => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all()),
            ])
            ->action(function (Collection $records, array $data): void {
                $result = Memberships::endAll($records->modelKeys(), (string) $data['ends_on'], filled($data['type'] ?? null) ? (int) $data['type'] : null);
                Notification::make()->title(trans_choice('memberships.bulk_ended', $result['ended'], ['count' => $result['ended']]))
                    ->body($result['later'] > 0 ? (string) __('memberships.bulk_later', ['count' => $result['later']]) : null)->success()->send();
            })->deselectRecordsAfterCompletion();
    }
}
