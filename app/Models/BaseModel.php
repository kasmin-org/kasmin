<?php

namespace App\Models;

use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Model;

/**
 * The parent of every model of Kasmin: points in time are stored in UTC and read in the time zone of the installation
 * (package 11, see StoresTimesInUtc).
 */
abstract class BaseModel extends Model
{
    use StoresTimesInUtc;

    /**
     * Whether one of the attributes has another content. isDirty() also says yes when only the keys of a JSON column are in another
     * order, and MySQL gives them back in an order of its own: what is saved without a change would count as changed.
     */
    public function contentChanged(string ...$attributes): bool
    {
        foreach ($attributes as $attribute) {
            if ($this->isDirty($attribute) && self::inOrder($this->getAttribute($attribute)) !== self::inOrder($this->getOriginal($attribute))) {
                return true;
            }
        }

        return false;
    }

    /** The value with the keys of its arrays in alphabetical order; lists stay as they are. */
    private static function inOrder(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::inOrder(...), $value);
    }
}
