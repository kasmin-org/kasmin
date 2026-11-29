<?php

namespace App\Support\People;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Families are not stored (R2, 0.34): everybody who is linked through child ↔ legal guardian belongs to one family –
 * siblings, half and step siblings, as far as the links are entered. Only running guardianships count (an ended one
 * links nobody any more). A family is the connected part of the graph of guardianships; its key is the smallest person id
 * in it, so the same people always get the same key while the links stay the same.
 *
 *   Alex ──┬── Kim              Kim and Sam: children of Alex; Sam also of Robin;
 *          └── Sam ──┬── Robin  Lou: child of Robin (half sibling of Sam).
 *                    │          → Alex, Kim, Sam, Robin and Lou are one family.
 *              Lou ──┘
 */
final class Families
{
    /**
     * The family key of every given person: the smallest person id of its family (a person without links is a family of
     * its own, with its own id as key). Works through the links layer by layer, with one query per layer.
     *
     * $asOf: the links running on that day (billing counts the family on the first day of the event, so a guardianship that
     * ends later – e.g. a child turning of age – never changes the discount afterwards); default today.
     *
     * @param  iterable<int|string>  $personIds
     * @return array<int, int> person id => family key
     */
    public static function keys(iterable $personIds, ?CarbonInterface $asOf = null): array
    {
        $day = ($asOf ?? now())->toDateString();
        $parent = [];
        $find = function (int $id) use (&$parent): int {
            $root = $id;
            while ($parent[$root] !== $root) {
                $root = $parent[$root];
            }
            while ($parent[$id] !== $root) {
                [$parent[$id], $id] = [$root, $parent[$id]];
            }

            return $root;
        };
        $frontier = [];
        foreach ($personIds as $id) {
            $id = (int) $id;
            if (! isset($parent[$id])) {
                $parent[$id] = $id;
                $frontier[] = $id;
            }
        }
        $asked = $parent;
        while ($frontier !== []) {
            $next = [];
            foreach (array_chunk($frontier, 500) as $chunk) {
                foreach (self::links($chunk, $day) as [$guardian, $child]) {
                    foreach ([$guardian, $child] as $id) {
                        if (! isset($parent[$id])) {
                            $parent[$id] = $id;
                            $next[] = $id;
                        }
                    }
                    $a = $find($guardian);
                    $b = $find($child);
                    if ($a !== $b) {
                        $parent[max($a, $b)] = min($a, $b);
                    }
                }
            }
            $frontier = $next;
        }
        $smallest = [];
        foreach (array_keys($parent) as $id) {
            $root = $find($id);
            $smallest[$root] = min($smallest[$root] ?? PHP_INT_MAX, $id);
        }
        $keys = [];
        foreach (array_keys($asked) as $id) {
            $keys[$id] = $smallest[$find($id)];
        }

        return $keys;
    }

    /** The family key of one person. */
    public static function key(int $personId): int
    {
        return self::keys([$personId])[$personId];
    }

    /**
     * Everybody in the family of the person, the person included, by id.
     *
     * @return list<int>
     */
    public static function members(int $personId): array
    {
        $seen = [$personId => true];
        $frontier = [$personId];
        while ($frontier !== []) {
            $next = [];
            foreach (array_chunk($frontier, 500) as $chunk) {
                foreach (self::links($chunk) as $pair) {
                    foreach ($pair as $id) {
                        if (! isset($seen[$id])) {
                            $seen[$id] = true;
                            $next[] = $id;
                        }
                    }
                }
            }
            $frontier = $next;
        }
        $ids = array_keys($seen);
        sort($ids);

        return $ids;
    }

    /** Whether two people belong to the same family. */
    public static function related(int $a, int $b): bool
    {
        $keys = self::keys([$a, $b]);

        return $keys[$a] === $keys[$b];
    }

    /**
     * Guardianships that touch these people and run on the day (default today).
     *
     * @param  list<int>  $ids
     * @return list<array{0: int, 1: int}> [guardian id, child id]
     */
    private static function links(array $ids, ?string $day = null): array
    {
        $day ??= now()->toDateString();

        return array_values(DB::table('guardianships')
            ->where(fn ($q) => $q->whereIn('guardian_id', $ids)->orWhereIn('child_id', $ids))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $day))
            ->get(['guardian_id', 'child_id'])
            ->map(fn ($row) => [(int) $row->guardian_id, (int) $row->child_id])->all());
    }
}
