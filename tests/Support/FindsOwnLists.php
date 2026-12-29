<?php

namespace Tests\Support;

use App\Models\FormField;
use App\Models\OwnList;
use App\Models\OwnListColumn;
use App\Support\Lists\ListColumns;
use App\Support\Lists\OwnLists;

/** The prepared own lists of the standard content (OwnListDefaults) by their names: "Kitchen", "Küche". */
trait FindsOwnLists
{
    private static function ownList(string $name): OwnList
    {
        return OwnList::query()->where('name', $name)->sole();
    }

    /** Its key among the lists of an event: the id. */
    private static function listKey(string $name): string
    {
        return (string) self::ownList($name)->id;
    }

    /** Puts another question onto the list, as the last column. */
    private static function addColumn(string $name, FormField $question): void
    {
        $list = self::ownList($name);
        OwnLists::save($list, ['columns' => [...$list->columns->map(fn (OwnListColumn $column): string => $column->key())->all(), ListColumns::question($question)]]);
    }
}
