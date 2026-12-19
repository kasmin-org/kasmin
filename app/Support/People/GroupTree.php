<?php

namespace App\Support\People;

use App\Models\Group;
use Closure;
use Collator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * The groups as a tree (N11, 42): a group can be a subgroup of another one, as deep as wanted, siblings in alphabetical order.
 *
 *   Team                 path "Team"
 *     Kitchen            path "Team › Kitchen"
 *       Washing up       path "Team › Kitchen › Washing up"
 *
 * Only mailings and address labels of a group include its subgroups (GroupMembers::withSubgroups()); roles, fields, forms and rules
 * are never passed on.
 *
 * @phpstan-type Branch array{id: int, name: string, path: string, above: list<int>, subgroups: int}
 */
final class GroupTree
{
    public const string SEPARATOR = ' › ';

    /**
     * Every group in the order of the tree: after the group it belongs to. "above" are the groups around it from the top, so its
     * level is their number.
     *
     * @return array<int, Branch>
     */
    public static function all(): array
    {
        $names = $below = [];
        foreach (Group::query()->get(['id', 'name', 'parent_id']) as $group) {
            $names[$group->id] = $group->name;
            $below[$group->parent_id ?? 0][] = $group->id;
        }
        $tree = [];
        // First the groups that belong to none; what is left then belongs to itself in a circle (two changes at the same moment).
        foreach ([$below[0] ?? [], array_keys($names)] as $tops) {
            self::add($tree, self::alphabetical($tops, $names), [], $names, $below);
        }

        return $tree;
    }

    /**
     * Adds groups with everything below them; one that is in the tree already ends a circle.
     *
     * @param  array<int, Branch>  $tree
     * @param  list<int>  $groups
     * @param  list<int>  $above
     * @param  array<int, string>  $names
     * @param  array<int, list<int>>  $below
     *
     * @param-out array<int, Branch> $tree
     */
    private static function add(array &$tree, array $groups, array $above, array $names, array $below): void
    {
        foreach ($groups as $id) {
            if (! isset($tree[$id])) {
                $subgroups = self::alphabetical($below[$id] ?? [], $names);
                $tree[$id] = ['id' => $id, 'name' => $names[$id], 'path' => implode(self::SEPARATOR, array_map(fn (int $up): string => $names[$up], [...$above, $id])), 'above' => $above, 'subgroups' => count($subgroups)];
                self::add($tree, $subgroups, [...$above, $id], $names, $below);
            }
        }
    }

    /**
     * @param  list<int>  $groups
     * @param  array<int, string>  $names
     * @return list<int>
     */
    private static function alphabetical(array $groups, array $names): array
    {
        $collator = new Collator(app()->getLocale());
        $collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON); // "Group 10" after "Group 9"
        usort($groups, fn (int $a, int $b): int => ((int) $collator->compare($names[$a], $names[$b])) * 2 + ($a <=> $b));

        return $groups;
    }

    /**
     * Groups to choose from, with their paths, in the order of the tree.
     *
     * @param  (Closure(Builder<Group>): mixed)|null  $which  narrows the groups down, e.g. to those kept by hand
     * @return array<int, string>
     */
    public static function options(?Closure $which = null): array
    {
        $paths = array_column(self::all(), 'path', 'id');
        if ($which === null) {
            return $paths;
        }
        $query = Group::query();
        $which($query);

        return array_intersect_key($paths, $query->get(['id'])->keyBy('id')->all());
    }

    /** The group with the groups above it: "Team › Kitchen". */
    public static function path(Group $group): string
    {
        $names = [];
        $seen = [];
        for ($up = $group; $up !== null && ! isset($seen[$up->id]); $up = $up->parent) {
            $seen[$up->id] = true;
            array_unshift($names, $up->name);
        }

        return implode(self::SEPARATOR, $names);
    }

    /**
     * The groups a group can be a subgroup of: not itself and none of its own subgroups.
     *
     * @return array<int, string>
     */
    public static function parentsFor(?Group $group): array
    {
        $tree = array_filter(self::all(), fn (array $branch): bool => $group === null || ($branch['id'] !== $group->id && ! in_array($group->id, $branch['above'], true)));

        return array_column($tree, 'path', 'id');
    }

    /**
     * The subgroups of a group, also those of its subgroups.
     *
     * @return list<Branch>
     */
    public static function below(Group $group): array
    {
        return array_values(array_filter(self::all(), fn (array $branch): bool => in_array($group->id, $branch['above'], true)));
    }

    /** Called when a group is saved: a group is never a subgroup of itself, also not through others. */
    public static function guard(Group $group): void
    {
        if ($group->exists && $group->parent_id !== null && $group->isDirty('parent_id') && ! array_key_exists($group->parent_id, self::parentsFor($group))) {
            throw ValidationException::withMessages(['parent' => (string) __('admin.group.parent_circle')]);
        }
    }
}
