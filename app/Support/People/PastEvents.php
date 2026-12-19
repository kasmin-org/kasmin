<?php

namespace App\Support\People;

use App\Models\EventRole;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Lists\EventLists;
use App\Support\Schema\Tables;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * How often people took part (N11): the events that are over and that a person was registered for, confirmed or attended – in one
 * series or in all, as a participant or in the team. The one definition for the filter and the column "Participations" of the list
 * of people, for REST and MCP.
 */
final class PastEvents
{
    /** In a role of the kind participant, or in one of the team of the event. */
    public const array KINDS = ['participant', 'team'];

    /** The number of past events of each person of the query around it (table people), as a subquery; an event counts once. */
    public static function count(?int $series = null, ?string $kind = null): QueryBuilder
    {
        $query = Participation::query()->join('events', 'events.id', '=', 'participations.event_id')
            ->whereColumn('participations.person_id', 'people.id')->whereIn('participations.status', EventLists::STATUSES)
            ->where('events.is_template', false)->where('events.ends_at', '<', now())
            ->when($series !== null, fn (Builder $q) => $q->where('events.event_series_id', $series));
        if ($kind !== null) {
            EventRole::whereKind($query, $kind === 'participant' ? ['participant'] : EventRole::TEAM_KINDS);
        }

        return $query->toBase()->selectRaw(Tables::sql('count(distinct {participations.event_id})'));
    }

    /**
     * Limits people to those with at least $min and at most $max past events.
     *
     * @param  Builder<Person>  $people
     * @return Builder<Person>
     */
    public static function between(Builder $people, ?int $min, ?int $max, ?int $series = null, ?string $kind = null): Builder
    {
        return $people->when($min !== null, fn (Builder $q) => $q->where(self::count($series, $kind), '>=', $min))
            ->when($max !== null, fn (Builder $q) => $q->where(self::count($series, $kind), '<=', $max));
    }
}
