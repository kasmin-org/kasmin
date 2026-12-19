<?php

namespace App\Support\Finance;

use App\Models\Event;
use App\Models\Participation;
use App\Support\People\Children;
use Illuminate\Support\Collection;

/**
 * The sibling discount of one family in one event (SD01–SD07). The family is a legal guardian and its children (P38); without
 * children and legal guardians (V6) there is none.
 *
 * - Who counts: everybody in a role that legal guardians register for – also e.g. junior counsellors, whose role has its own price.
 * - The oldest child is the first and pays the full price; without a date of birth a child comes last, twins as registered.
 * - staggered: the 2nd child gets the amount once, the 3rd child twice … up to the cap position;
 * - all: every child gets the amount once at least N children take part.
 *
 *   amount 25.00, staggered, cap 3:  Ann 15 (junior counsellor 300.00)  ─  300.00
 *                                    Ben 12 (child 450.00)  −25.00      =  425.00
 *                                    Cat 10 (child 450.00)  −50.00      =  400.00
 *                                    Dan  8 (child 450.00)  −50.00      =  400.00   (cap)
 */
class SiblingDiscounts
{
    /**
     * @param  Collection<int, Participation>  $participations  participations of one family in the event
     * @return array<int, array{position: int, discount: int}> keyed by participation id; position 0: does not count
     */
    public function compute(Event $event, Collection $participations): array
    {
        $result = $participations->mapWithKeys(fn (Participation $p) => [$p->id => ['position' => 0, 'discount' => 0]])->all();
        if (! Children::used()) {
            return $result;
        }
        $byGuardians = $event->roles->where('registered_by', 'guardian')->pluck('role_key')->all();
        $children = $participations->filter(fn (Participation $p) => in_array($p->role_key, $byGuardians, true))
            ->sortBy(fn (Participation $p) => [$p->person?->birth_date?->getTimestamp() ?? PHP_INT_MAX, $p->id])->values();
        foreach ($children as $i => $p) {
            $position = $i + 1;
            $result[$p->id] = ['position' => $position, 'discount' => match ($event->sibling_mode) {
                'staggered' => $event->sibling_amount_cents * (min($position, $event->sibling_cap_position ?? PHP_INT_MAX) - 1),
                'all' => $children->count() >= $event->sibling_min_children ? $event->sibling_amount_cents : 0,
                default => 0,
            }];
        }

        return $result;
    }
}
