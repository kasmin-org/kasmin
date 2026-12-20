<?php

namespace App\Filament\Support;

use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use App\Support\People\MemberDates;
use App\Support\People\Memberships;
use App\Support\Schema\Tables;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Memberships in the list of people: the membership, the days of joining and leaving as columns, filters by type and state on a
 * day or in a period ("who was a member in 2015?") and by years of membership, and the bulk action "End membership on …". Kept
 * apart from PeopleTable, which only hooks these in.
 */
final class MembershipColumns
{
    /**
     * The memberships of the shown people with their types and events, in one query each – never one per row.
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function eagerLoad(Builder $query): Builder
    {
        return $query->with('memberships.type', 'memberships.participation.event');
    }

    /**
     * The membership a row shows. Without a period: the running one (the earliest begun of several), else the one that begins
     * next, else the last ended one. With the period of the filter: the one that ran in it – a lasting one before one for the
     * duration of an event –, so that "members in 2015" shows what somebody was in 2015.
     *
     * @param  array{0: string, 1: string}|null  $period  first and last day
     */
    public static function shown(Person $person, ?array $period = null): ?Membership
    {
        $all = $person->memberships->sortBy(fn (Membership $m) => $m->getAttribute('starts_on')?->toDateString());
        if ($period !== null) {
            $then = $all->filter(fn (Membership $m): bool => self::runsIn($m, $period))->sortBy(fn (Membership $m): int => (int) $m->isForEvent());
            if ($then->isNotEmpty()) {
                return $then->first();
            }
        }

        return $all->first(fn (Membership $m) => Memberships::status($m) === 'running')
            ?? $all->first(fn (Membership $m) => Memberships::status($m) === 'future')
            ?? $all->sortByDesc(fn (Membership $m) => $m->getAttribute('ends_on')?->toDateString())->first();
    }

    /** @param  array{0: string, 1: string}  $period */
    private static function runsIn(Membership $membership, array $period): bool
    {
        $starts = (string) $membership->getAttribute('starts_on')?->toDateString();
        $ends = $membership->getAttribute('ends_on')?->toDateString();

        return $starts <= $period[1] && ($ends === null || ($ends >= $period[0] && $ends >= $starts));
    }

    /** @return list<TextColumn> */
    public static function columns(): array
    {
        $shown = fn (Person $record, HasTable $livewire): ?Membership => self::shown($record, self::period($livewire->getTableFilterState('membership_state') ?? []));

        return [
            TextColumn::make('membership_type')->label(__('memberships.column_type'))->toggleable()->placeholder('–')
                ->state(fn (Person $record, HasTable $livewire) => self::label($record, $shown($record, $livewire)))->badge()->wrap() // a long type wraps (on a phone also by the theme)
                ->color(fn (Person $record, HasTable $livewire) => ($m = $shown($record, $livewire)) === null ? 'gray' : match (Memberships::status($m)) {
                    'running' => 'success', 'future' => 'info', default => 'gray',
                }),
            // The days of joining and leaving only on request (and never on a phone); the badge says whether a membership runs.
            TextColumn::make('member_joined')->label(__('memberships.joined'))->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md')->date()->placeholder('–')
                ->state(fn (Person $record) => MemberDates::of($record)['joined']),
            TextColumn::make('member_left')->label(__('memberships.left'))->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md')->date()->placeholder('–')
                ->state(fn (Person $record) => MemberDates::of($record)['left']),
        ];
    }

    private static function label(Person $person, ?Membership $m): ?string
    {
        if ($m === null) {
            return NewsletterColumns::only($person) ? (string) __('newsletter.states.only') : null; // N11
        }
        $status = Memberships::status($m);
        // For the duration of an event: which one, so that it is not taken for a lasting membership of the type.
        $event = $m->isForEvent() ? ' – '.($m->participation->event->title ?? __('event_memberships.for_an_event')) : '';

        return $m->type?->label().$event.($status !== 'running' ? ' ('.__('memberships.statuses.'.$status).')' : '');
    }

    /**
     * Filter: membership of a type (or any), running, ended, beginning later or none – on a day (default today) or, with a last
     * day, at any time in a period. Memberships for the duration of an event count unless they are left out.
     */
    public static function filter(): Filter
    {
        return Filter::make('membership_state')->label(__('memberships.filter'))->schema([
            Select::make('state')->label(__('memberships.filter_state'))->placeholder(__('filament-tables::table.filters.select.placeholder'))->options(__('memberships.filter_states')),
            Select::make('type')->searchable()->label(__('memberships.type'))->placeholder(__('memberships.all_types'))
                ->options(fn () => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all()),
            DatePicker::make('on')->label(__('memberships.filter_on'))->helperText(__('memberships.filter_on_hint')),
            DatePicker::make('until')->label(__('memberships.filter_until'))->helperText(__('memberships.filter_until_hint')),
            // "Whole year" only fills in the two days above.
            Select::make('year')->label(__('memberships.filter_year'))->placeholder('–')->options(fn () => self::years())->live()->dehydrated(false)
                ->afterStateUpdated(function (mixed $state, Set $set): void {
                    if (is_numeric($state)) {
                        $set('on', sprintf('%04d-01-01', (int) $state));
                        $set('until', sprintf('%04d-12-31', (int) $state));
                        $set('year', null);
                    }
                }),
            Select::make('kind')->label(__('event_memberships.filter_kind'))->placeholder(__('event_memberships.filter_kinds.all'))->options(['lasting' => __('event_memberships.filter_kinds.lasting'), 'event' => __('event_memberships.filter_kinds.event')]),
        ])->query(fn (Builder $query, array $data) => self::apply($query, $data))
            ->indicateUsing(fn (array $data) => filled($data['state'] ?? null) ? __('memberships.filter').': '.__('memberships.filter_states.'.$data['state'])
                .(filled($data['type'] ?? null) ? ' · '.MembershipType::query()->find((int) $data['type'])?->label() : '')
                .(in_array($data['kind'] ?? null, ['lasting', 'event'], true) ? ' · '.__('event_memberships.filter_kinds.'.$data['kind']) : '')
                .(($period = self::period($data)) !== null ? ' · '.Carbon::parse($period[0])->isoFormat('L').($period[1] !== $period[0] ? ' – '.Carbon::parse($period[1])->isoFormat('L') : '') : '') : null);
    }

    /** Filter: members for at least so many years, for jubilees. */
    public static function yearsFilter(): Filter
    {
        return Filter::make('member_years')->label(__('memberships.filter_years'))->schema([
            TextInput::make('years')->label(__('memberships.filter_years'))->numeric()->integer()->minValue(1)->maxValue(150)->suffix(__('memberships.years'))->helperText(__('memberships.filter_years_hint')),
        ])->query(fn (Builder $query, array $data) => is_numeric($data['years'] ?? null) && (int) $data['years'] > 0 ? MemberDates::memberForYears($query, (int) $data['years']) : $query)
            ->indicateUsing(fn (array $data) => is_numeric($data['years'] ?? null) && (int) $data['years'] > 0 ? __('memberships.filter_years_chip', ['years' => (int) $data['years']]) : null);
    }

    /** @return array<int, string> the years with memberships, newest first */
    private static function years(): array
    {
        $first = Membership::query()->min('starts_on');
        $now = (int) LocalTime::today()->format('Y');
        $years = range($now, min($now, is_string($first) ? (int) substr($first, 0, 4) : $now));

        return array_combine($years, array_map(strval(...), $years));
    }

    /**
     * The days the filter is about, when a day is given: one day, or from the day to the last day.
     *
     * @param  array<array-key, mixed>  $data
     * @return array{0: string, 1: string}|null
     */
    public static function period(array $data): ?array
    {
        if (blank($data['on'] ?? null) && blank($data['until'] ?? null)) {
            return null;
        }
        $from = filled($data['on'] ?? null) ? Carbon::parse(self::text($data['on']))->toDateString() : LocalTime::today()->toDateString();
        $to = filled($data['until'] ?? null) ? Carbon::parse(self::text($data['until']))->toDateString() : $from;

        return [$from, max($from, $to)];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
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
        [$from, $to] = self::period($data) ?? [LocalTime::today()->toDateString(), LocalTime::today()->toDateString()];
        $type = filled($data['type'] ?? null) ? (int) self::text($data['type']) : null;
        $kind = $data['kind'] ?? null;
        // Ended on the day before its first day: the membership never came into effect and runs on no day.
        $ofType = fn (Builder $q) => $q->when($type !== null, fn (Builder $q) => $q->where('membership_type_id', $type))
            ->when($kind === 'lasting', fn (Builder $q) => $q->whereNull('participation_id'))->when($kind === 'event', fn (Builder $q) => $q->whereNotNull('participation_id'))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereRaw(Tables::sql('DATE({ends_on}) >= DATE({starts_on})')));
        $running = fn (Builder $q) => $ofType($q)->whereDate('starts_on', '<=', $to)->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from));

        return match ($state) {
            'running' => $query->whereHas('memberships', $running),
            'future' => $query->whereHas('memberships', fn (Builder $q) => $ofType($q)->whereDate('starts_on', '>', $to)),
            // Ended: had one, and none runs on the day or in the period.
            'ended' => $query->whereHas('memberships', fn (Builder $q) => $ofType($q)->whereNotNull('ends_on')->whereDate('ends_on', '<', $from))->whereDoesntHave('memberships', $running),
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
