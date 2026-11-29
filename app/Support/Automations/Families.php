<?php

namespace App\Support\Automations;

use App\Models\Participation;
use App\Models\Person;
use App\Support\People\Families as PeopleFamilies;
use Illuminate\Support\Collection;

/**
 * Groups participations by family (everybody linked through legal guardians, R2), so a family gets one mail per
 * recipient listing its children (MM03), sent to the legal guardians, or to the person itself if it has none (adults,
 * MM02). Each recipient only hears about the children it gets mails for: in a patchwork family the legal guardian of one
 * child does not get the mail about a half sibling it is not a legal guardian of.
 *
 * @phpstan-type Family array{key: string, children: list<Person>, recipients: list<Person>, participations: list<Participation>, for: array<int, list<Person>>}
 */
class Families
{
    /**
     * @param  Collection<int, Participation>  $participations
     * @return Collection<string, Family>
     */
    public static function group(Collection $participations, string $to = 'guardians'): Collection
    {
        $participations = (new \Illuminate\Database\Eloquent\Collection($participations->all()))->loadMissing('person.guardians');
        $keys = PeopleFamilies::keys($participations->reject(fn (Participation $p) => $p->isOwn())->pluck('person_id')->all());
        /** @var Collection<string, Family> $result */
        $result = new Collection;
        foreach ($participations as $p) {
            $person = $p->person;
            if ($person === null) {
                continue;
            }
            // Own registrations are private (PE05a): never together with the family.
            $key = $p->isOwn() ? 'person:'.$person->id : 'family:'.($keys[$person->id] ?? $person->id);
            $entry = $result->get($key, ['key' => $key, 'children' => [], 'recipients' => [], 'participations' => [], 'for' => []]);
            $entry['children'][] = $person;
            $entry['participations'][] = $p;
            $recipients = match ($to) {
                'person' => [$person],
                'both' => $p->isOwn() ? [$person] : array_merge($person->guardians->all(), [$person]),
                default => $p->isOwn() ? [$person] : ($person->guardians->all() ?: [$person]),
            };
            foreach ($recipients as $r) {
                if (! collect($entry['recipients'])->contains('id', $r->id)) {
                    $entry['recipients'][] = $r;
                }
                $entry['for'][$r->id][] = $person;
            }
            $result->put($key, $entry);
        }

        return $result;
    }

    /**
     * The children a recipient hears about in the mail of its family.
     *
     * @param  array{children: list<Person>, for?: array<int, list<Person>>}  $family
     * @return list<Person>
     */
    public static function childrenFor(array $family, Person $recipient): array
    {
        return $family['for'][$recipient->id] ?? $family['children'];
    }

    /** @param  array{children: list<Person>}  $family */
    public static function label(array $family): string
    {
        return implode(', ', array_map(fn (Person $p) => $p->fullName(), $family['children']));
    }
}
