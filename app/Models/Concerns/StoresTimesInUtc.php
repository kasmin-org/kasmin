<?php

namespace App\Models\Concerns;

use App\Support\LocalTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Points in time are stored in UTC and come out of the model in the time zone of the installation (package 11, P07).
 *
 * - Reading: a date-time attribute (the timestamps and the casts datetime / immutable_datetime) is the same point in time,
 *   in the local time zone – what Blade, mails, PDFs and Filament show is local time without converting it again.
 * - Writing: whatever is set (a Carbon in any time zone, a text with an offset, a text without one as Filament and the
 *   framework write it, in UTC) is stored as UTC.
 * - Dates (casts date / immutable_date / date:…) are calendar days without a time zone and stay as they are.
 *
 * @mixin Model
 */
trait StoresTimesInUtc
{
    /** @var array<string, bool> per class and attribute: whether it is a point in time */
    private static array $instantAttributes = [];

    /**
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    protected function transformModelValue($key, $value)
    {
        $value = parent::transformModelValue($key, $value);
        if ($value instanceof CarbonInterface && $this->isPointInTime($key)) {
            return $value->setTimezone(LocalTime::timezone());
        }

        return $value;
    }

    /**
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    public function setAttribute($key, $value)
    {
        if ($value !== null && $value !== '' && $this->isPointInTime($key) && ! $this->hasSetMutator($key) && ! $this->hasAttributeSetMutator($key)) {
            $value = $this->asDateTime($value)->utc();
        }

        return parent::setAttribute($key, $value);
    }

    /** Whether an attribute holds a point in time (stored in UTC) rather than a date. */
    public function isPointInTime(string $key): bool
    {
        $id = static::class.'.'.$key;
        if (! array_key_exists($id, self::$instantAttributes)) {
            $cast = $this->getCasts()[$key] ?? null;
            $type = is_string($cast) ? strtolower(explode(':', $cast, 2)[0]) : null;
            self::$instantAttributes[$id] = in_array($type, ['datetime', 'immutable_datetime'], true)
                || ($type === null && in_array($key, $this->getDates(), true));
        }

        return self::$instantAttributes[$id];
    }
}
