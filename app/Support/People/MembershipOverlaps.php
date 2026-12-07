<?php

namespace App\Support\People;

use App\Filament\Resources\People\PersonResource;
use App\Models\Membership;
use App\Models\Person;
use App\Support\LocalTime;
use App\Support\Schema\Tables;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Memberships that overlap (02b, review 0.50 / 3B). Since 02b a person has at most one membership on any day (Memberships);
 * older versions allowed memberships of different types at the same time (an event moved over a membership no longer causes
 * one: its membership for the duration ends the day before, 4B). Nothing is changed by itself: the system status lists the people with their memberships and a link, an
 * administrator corrects them (end one the day before the other begins, or delete one entered by mistake). The upgrade
 * of 02b stored what it found then (system_meta "membership_overlaps_at_upgrade"); the list itself is computed on every call.
 */
class MembershipOverlaps
{
    public const NOTIFICATION = 'membership_overlaps';

    /** The filter of the list of people (package 16). */
    public const string FILTER = 'membership_overlaps';

    /** At most this many people are listed; the count says how many there are. */
    public const LISTED = 50;

    /**
     * The ids of the people with overlapping memberships, sorted. Two memberships overlap when each begins on or before the
     * last day of the other (an open one has none).
     *
     * @return list<int>
     */
    public static function personIds(): array
    {
        return array_values(DB::table('memberships as a')
            ->join('memberships as b', fn ($join) => $join->on('a.person_id', '=', 'b.person_id')->on('a.id', '<', 'b.id'))
            // DATE(): SQLite keeps "2020-01-01" and "2020-01-01 00:00:00" side by side; MariaDB/MySQL have real dates.
            ->whereRaw(Tables::sql("DATE({a.starts_on}) <= COALESCE(DATE({b.ends_on}), '9999-12-31') AND DATE({b.starts_on}) <= COALESCE(DATE({a.ends_on}), '9999-12-31')"))
            // Package 18: a membership that ended on the day before its first day (never paid) runs on no day.
            ->whereRaw(Tables::sql("COALESCE(DATE({a.ends_on}), '9999-12-31') >= DATE({a.starts_on}) AND COALESCE(DATE({b.ends_on}), '9999-12-31') >= DATE({b.starts_on})"))
            ->distinct()->orderBy('a.person_id')->pluck('a.person_id')->map(fn ($id) => (int) $id)->unique()->all());
    }

    /**
     * Package 16: the list of people filtered to those with overlapping memberships (the filter "Overlapping memberships" of
     * PeopleTable) – the button of the notification.
     */
    public static function peopleUrl(): string
    {
        return url('/admin/people').'?'.http_build_query(['filters' => [self::FILTER => ['isActive' => 'true']]]);
    }

    /**
     * The people (at most LISTED) with all their memberships that overlap another one.
     *
     * @return list<array{person: Person, memberships: Collection<int, Membership>, url: string}>
     */
    public static function people(): array
    {
        $ids = array_slice(self::personIds(), 0, self::LISTED);
        $people = Person::query()->whereIn('id', $ids)->with(['memberships' => fn ($q) => $q->with('type', 'participation.event')->orderBy('starts_on')->orderBy('id')])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();
        $found = [];
        foreach ($people as $person) {
            $all = $person->memberships;
            $overlapping = $all->filter(fn (Membership $m) => $all->contains(fn (Membership $other) => $other->id !== $m->id && self::overlap($m, $other)))->values();
            $found[] = ['person' => $person, 'memberships' => $overlapping, 'url' => PersonResource::getUrl('view', ['record' => $person])];
        }

        return $found;
    }

    private static function overlap(Membership $a, Membership $b): bool
    {
        $end = fn (Membership $m) => $m->getAttribute('ends_on')?->toDateString() ?? '9999-12-31';
        $start = fn (Membership $m) => (string) $m->getAttribute('starts_on')?->toDateString();

        return $start($a) <= $end($b) && $start($b) <= $end($a) && $start($a) <= $end($a) && $start($b) <= $end($b);
    }

    /** "Member 01.01.2020 – open" for the list. */
    public static function describe(Membership $membership): string
    {
        $ends = $membership->getAttribute('ends_on');
        $event = $membership->participation?->event;

        return ($membership->type?->label() ?? '?').' '.$membership->getAttribute('starts_on')?->isoFormat('L').' – '.($ends !== null ? $ends->isoFormat('L') : __('memberships.open'))
            .($event !== null ? ' ('.__('event_memberships.for_event', ['event' => $event->title]).')' : '');
    }

    /**
     * The check of the system status: none while nothing overlaps.
     *
     * @return list<array<string, mixed>>
     */
    public static function checks(): array
    {
        $ids = self::personIds();
        if ($ids === []) {
            return [];
        }
        $upgrade = json_decode((string) DB::table('system_meta')->where('key', 'membership_overlaps_at_upgrade')->value('value'), true);
        $detail = trans_choice('memberships.overlaps.detail', count($ids), ['count' => count($ids)]);
        if (is_array($upgrade) && isset($upgrade['people'], $upgrade['at']) && (int) $upgrade['people'] > 0) {
            $detail .= ' '.__('memberships.overlaps.at_upgrade', ['count' => (int) $upgrade['people'], 'date' => LocalTime::fromDatabase((string) $upgrade['at'])?->isoFormat('L')]);
        }
        if (count($ids) > self::LISTED) {
            $detail .= ' '.__('memberships.overlaps.first', ['count' => self::LISTED]);
        }

        return [[
            'key' => 'membership_overlaps', 'label' => __('memberships.overlaps.label'), 'status' => 'warning', 'url' => SystemStatus::docsUrl('admin/memberships'),
            'detail' => $detail, 'overlaps' => self::people(),
        ]];
    }

    /** Raises the system notification while memberships overlap, resolves it afterwards. */
    public static function notify(SystemNotifications $notifications): void
    {
        $count = count(self::personIds());
        if ($count === 0) {
            $notifications->resolve(self::NOTIFICATION);

            return;
        }
        $notifications->raise(self::NOTIFICATION, 'warning',
            ['de' => (string) trans('memberships.overlaps.notification_title', [], 'de'), 'en' => (string) trans('memberships.overlaps.notification_title', [], 'en')],
            ['de' => (string) trans_choice('memberships.overlaps.notification', $count, ['count' => $count], 'de'), 'en' => (string) trans_choice('memberships.overlaps.notification', $count, ['count' => $count], 'en')]);
    }
}
