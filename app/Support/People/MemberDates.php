<?php

namespace App\Support\People;

use App\Models\Membership;
use App\Models\Person;
use App\Support\LocalTime;
use App\Support\Schema\Tables;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Whether somebody is a member, since when and until when – always worked out from the memberships, never stored: a date kept
 * in a field of the person would have to be corrected by hand with every membership that is added, moved or deleted.
 *
 * - status: running (a membership runs today), future (one begins later), ended (the last one has ended) or never; "day" is the
 *   first day of the next one (future) or the last day of the last one (ended). Memberships for the duration of an event count.
 * - joined: the first day of the first lasting membership (not one for the duration of an event).
 * - left: the last day of the last lasting membership – only when none is open: while a membership has no last day the person
 *   has not left, whatever ended before it.
 * A membership that ended on the day before its first day never came into effect and counts nowhere.
 *
 * @phpstan-type Dates array{status: 'running'|'future'|'ended'|'never', day: string|null, joined: string|null, left: string|null}
 */
final class MemberDates
{
    public const array NEVER = ['status' => 'never', 'day' => null, 'joined' => null, 'left' => null];

    /**
     * From the memberships of the person as they are loaded (lists load them for all rows at once, MembershipColumns::eagerLoad()).
     *
     * @return Dates
     */
    public static function of(Person $person): array
    {
        return self::from($person->memberships->map(fn (Membership $m): array => self::row($m))->all());
    }

    /**
     * For many people with one query: own lists, exports and mails ask for hundreds of people at once.
     *
     * @param  array<array-key, int>  $people
     * @return array<int, Dates> by person; who has no membership is left out (NEVER)
     */
    public static function forPeople(array $people): array
    {
        $rows = [];
        foreach (array_chunk(array_values(array_unique($people)), 1000) as $ids) {
            foreach (Membership::query()->whereIntegerInRaw('person_id', $ids)->orderBy('id')->get(['person_id', 'starts_on', 'ends_on', 'participation_id']) as $membership) {
                $rows[$membership->person_id][] = self::row($membership);
            }
        }

        return array_map(self::from(...), $rows);
    }

    /**
     * The full years somebody has been a member: since the day of joining, for who has a lasting membership that runs today – null
     * for everybody else. For jubilees ("a member for 25 years"); a break in between is not taken off.
     */
    public static function years(Person $person): ?int
    {
        $runs = $person->memberships->contains(fn (Membership $m): bool => ! $m->isForEvent() && self::runsToday(self::row($m)));
        $joined = self::of($person)['joined'];

        return $runs && $joined !== null ? (int) Carbon::parse($joined)->diffInYears(LocalTime::today()) : null;
    }

    /**
     * The status in words with what somebody is today: "Regular member – running", "begins on 01/01/2027", "ended on 28/02/2023" or
     * "never a member". Needs the memberships with their types (and, for one for the duration of an event, nothing more).
     */
    public static function summary(Person $person): string
    {
        $types = $person->memberships->filter(fn (Membership $m): bool => self::runsToday(self::row($m)))
            ->map(fn (Membership $m): string => $m->type?->label().($m->isForEvent() ? ' ('.__('event_memberships.for_an_event').')' : ''))->unique()->implode(', ');

        return ($types !== '' ? $types.' – ' : '').self::statusText(self::of($person));
    }

    /**
     * "running", "begins on 01/01/2027", "ended on 28/02/2023" or "never a member".
     *
     * @param  Dates  $dates
     */
    public static function statusText(array $dates): string
    {
        return (string) __('memberships.member_status.'.$dates['status'], ['date' => $dates['day'] !== null ? Carbon::parse($dates['day'])->isoFormat('L') : '']);
    }

    /**
     * The people who have a lasting membership that runs today and joined at least $years years ago ("members for 25 years").
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function memberForYears(Builder $query, int $years): Builder
    {
        $today = LocalTime::today();
        $valid = fn (Builder $q) => $q->whereNull('participation_id')->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereRaw(Tables::sql('DATE({ends_on}) >= DATE({starts_on})')));

        return $query->whereHas('memberships', fn (Builder $q) => $valid($q)->whereDate('starts_on', '<=', $today->toDateString())->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today->toDateString())))
            ->whereHas('memberships', fn (Builder $q) => $valid($q)->whereDate('starts_on', '<=', $today->copy()->subYears(max(0, $years))->toDateString()));
    }

    /** @param  array{starts: string, ends: string|null, lasting: bool}  $row */
    private static function runsToday(array $row): bool
    {
        $today = LocalTime::today()->toDateString();

        return $row['starts'] !== '' && $row['starts'] <= $today && ($row['ends'] === null || ($row['ends'] >= $today && $row['ends'] >= $row['starts']));
    }

    /** @return array{starts: string, ends: string|null, lasting: bool} */
    private static function row(Membership $membership): array
    {
        return ['starts' => self::day($membership->getAttribute('starts_on')) ?? '', 'ends' => self::day($membership->getAttribute('ends_on')), 'lasting' => ! $membership->isForEvent()];
    }

    /**
     * @param  array<array-key, array{starts: string, ends: string|null, lasting: bool}>  $memberships
     * @return Dates
     */
    private static function from(array $memberships): array
    {
        $today = LocalTime::today()->toDateString();
        $valid = array_values(array_filter($memberships, fn (array $m): bool => $m['starts'] !== '' && ($m['ends'] === null || $m['ends'] >= $m['starts'])));
        if ($valid === []) {
            return self::NEVER;
        }
        $lasting = array_values(array_filter($valid, fn (array $m): bool => $m['lasting']));
        $open = array_filter($lasting, fn (array $m): bool => $m['ends'] === null) !== [];
        $dates = ['joined' => $lasting !== [] ? min(array_column($lasting, 'starts')) : null,
            'left' => $lasting !== [] && ! $open ? max(array_map(fn (array $m): string => (string) $m['ends'], $lasting)) : null];
        if (array_filter($valid, self::runsToday(...)) !== []) {
            return ['status' => 'running', 'day' => null] + $dates;
        }
        $later = array_filter(array_column($valid, 'starts'), fn (string $day): bool => $day > $today);

        return $later !== [] ? ['status' => 'future', 'day' => min($later)] + $dates
            : ['status' => 'ended', 'day' => max(array_map(fn (array $m): string => (string) $m['ends'], $valid))] + $dates;
    }

    private static function day(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (is_string($value) && $value !== '' ? substr($value, 0, 10) : null);
    }
}
