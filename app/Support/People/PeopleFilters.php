<?php

namespace App\Support\People;

use App\Models\Person;
use App\Support\LocalTime;
use App\Support\Mail\Letters;
use App\Support\Schema\Tables;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The filters of the list of people that the admin interface and the REST API share: one rule, two ways to ask.
 *
 * - membership: running, future (begins later), ended or none – on a day (default today) or, with a last day, at any time in a
 *   period ("who was a member in 2015?"); of one type or of all; memberships for the duration of an event count unless the
 *   kind says lasting.
 * - reach: by post (letters), by e-mail, or not at all (no e-mail address, no letters, no legal guardian).
 */
final class PeopleFilters
{
    /** The states of the filter of memberships. */
    public const array STATES = ['running', 'future', 'ended', 'none'];

    /** The ways people are reached. */
    public const array REACH = ['post', 'unreachable', 'email'];

    /**
     * @param  Builder<Person>  $query
     * @param  array<array-key, mixed>  $data  state, type (id), on, until (days), kind (lasting or event)
     * @return Builder<Person>
     */
    public static function membership(Builder $query, array $data): Builder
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

    /**
     * The days the filter of memberships is about, when a day is given: one day, or from the day to the last day.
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

    /**
     * How people are reached: post (letters instead of mails), email, or unreachable (no e-mail address, no letters, no legal
     * guardian who gets the mails). Without letters by post nobody is "post".
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function reach(Builder $query, ?string $value): Builder
    {
        $noEmail = fn (Builder $q) => $q->whereDoesntHave('contactPoints', fn (Builder $c) => $c->where('type', 'email'));

        return match ($value) {
            'post' => $query->where('postal_mail', true),
            'unreachable' => $noEmail($query->when(Letters::used(), fn (Builder $q) => $q->where('postal_mail', false)))->whereDoesntHave('guardians'),
            'email' => $query->when(Letters::used(), fn (Builder $q) => $q->where('postal_mail', false))->whereHas('contactPoints', fn (Builder $c) => $c->where('type', 'email')),
            default => $query,
        };
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
