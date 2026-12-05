<?php

namespace App\Support\People;

use App\Support\LocalTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Families are not stored (P38, 0.44): a family is a legal guardian and the children it is the legal guardian of. Every
 * child has exactly one legal guardian, so siblings are the children of the same legal guardian – there is no patchwork
 * any more. Only running guardianships count (an ended one links nobody any more). The family key is the id of the legal
 * guardian; a person without a legal guardian is the key of its own family (with its children, if it has some).
 *
 *   Alex ──┬── Kim              Kim and Sam: children of Alex → family "Alex" (Alex, Kim, Sam).
 *          └── Sam              Lou: child of Robin → family "Robin" (Robin, Lou).
 *   Robin ──── Lou              Pat: nobody's child, no children → family "Pat" (Pat alone).
 */
final class Families
{
    /**
     * The family key of every given person: the id of its legal guardian, or its own id for a person without one.
     *
     * $asOf: the guardianships running on that day (billing counts the family on the first day of the event, so a
     * guardianship that ends later – e.g. a child turning of age, or a change of the legal guardian – never changes the
     * discount afterwards); default today.
     *
     * @param  iterable<int|string>  $personIds
     * @return array<int, int> person id => family key
     */
    public static function keys(iterable $personIds, ?CarbonInterface $asOf = null): array
    {
        $day = ($asOf ?? LocalTime::today())->toDateString();
        $keys = [];
        foreach ($personIds as $id) {
            $keys[(int) $id] = (int) $id;
        }
        foreach (array_chunk(array_keys($keys), 500) as $chunk) {
            // At most one guardianship of a child runs on a day; of two (a change on that very day) the later one counts.
            foreach (self::running(DB::table('guardianships')->whereIn('child_id', $chunk), $day)->orderBy('id')->get(['guardian_id', 'child_id']) as $row) {
                $keys[(int) $row->child_id] = (int) $row->guardian_id;
            }
        }

        return $keys;
    }

    /** The family key of one person. */
    public static function key(int $personId): int
    {
        return self::keys([$personId])[$personId];
    }

    /**
     * Everybody in the family of the person, the person included, by id: its legal guardian and that one's children, or –
     * for a person without a legal guardian – itself and its own children.
     *
     * @return list<int>
     */
    public static function members(int $personId): array
    {
        $head = self::key($personId);
        $ids = [$head, ...self::running(DB::table('guardianships')->where('guardian_id', $head), LocalTime::today()->toDateString())->pluck('child_id')->map(fn ($id) => (int) $id)->all()];
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /** Whether two people belong to the same family. */
    public static function related(int $a, int $b): bool
    {
        $keys = self::keys([$a, $b]);

        return $keys[$a] === $keys[$b];
    }

    /** Guardianships that run on the day. */
    private static function running(Builder $query, string $day): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $day));
    }
}
