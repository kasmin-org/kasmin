<?php

namespace App\Support\Database;

use App\Support\LocalTime;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Package 11 (P07): every point in time goes to the database in UTC. The query builder writes a DateTime as the text of
 * its own time zone; a point in time in the local time zone (as the models give it, LocalTime::now()) would so be compared
 * with or written as local time. This turns it into UTC first. Values in UTC – now(), dates (midnight UTC) – stay as they
 * are.
 */
trait BindsTimesInUtc
{
    /**
     * @param  array<array-key, mixed>  $bindings
     * @return array<array-key, mixed>
     */
    public function prepareBindings(array $bindings)
    {
        foreach ($bindings as $key => $value) {
            if (LocalTime::needsUtc($value)) {
                /** @var \DateTimeInterface $value */
                $bindings[$key] = DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
            }
        }

        return parent::prepareBindings($bindings);
    }
}
