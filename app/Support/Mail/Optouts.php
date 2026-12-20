<?php

namespace App\Support\Mail;

use App\Models\Consent;
use App\Models\Person;

/**
 * Who does not want which mails: the newsletter, or all information mails. The latest choice counts. Mails about own
 * registrations and invoices are always sent.
 */
class Optouts
{
    public static function latest(int $personId, string $kind): ?bool
    {
        $granted = Consent::query()->where('person_id', $personId)->where('kind', $kind)->latest('id')->value('granted');

        return $granted === null ? null : (bool) $granted;
    }

    public static function set(Person $person, string $kind, bool $granted, string $source): void
    {
        if (self::latest($person->id, $kind) !== $granted) {
            Consent::query()->create(['person_id' => $person->id, 'kind' => $kind, 'granted' => $granted, 'source' => $source]);
        }
    }

    /**
     * People who do not want these mails.
     *
     * @return list<int>
     */
    public static function people(string $kind): array
    {
        return array_values(Consent::query()->where('kind', $kind)->orderBy('id')->get()->groupBy('person_id')
            ->filter(fn ($rows) => $rows->last()?->granted === false)->keys()->map(fn ($id) => (int) $id)->all());
    }
}
