<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Automations\Action;
use App\Support\Automations\Subjects;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Mail\Notifier;
use App\Support\People\Children;

/**
 * A02 "start season": children of the previous event of the same series are registered for the new event if their
 * age still fits (config: role, default child); those who are too old are proposed for the next role (config:
 * next_role, default junior_counsellor) or for leaving – as a notice to the team. Children on the waitlist of the
 * previous event stay on the waitlist of the new one with their date (WL08).
 */
class StartSeason implements Action
{
    public function plan(Automation $automation, ?Event $event): array
    {
        $items = [];
        foreach ($this->candidates($automation, $event) as $c) {
            $items[] = [
                'key' => $c['kind'].':'.$c['person']->id,
                'label' => __('automations.items.season_'.$c['kind'], ['name' => $c['person']->fullName(), 'age' => $c['age']]),
            ];
        }

        return $items;
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        [$kind, $id] = explode(':', $item['key']);
        $person = Person::query()->find((int) $id);
        if ($event === null || $person === null) {
            return 'skipped';
        }
        if ($kind === 'waitlist') {
            // Stays on the waitlist with the date of the first registration, so nobody loses the place in the queue (WL08).
            $old = Participation::query()->where('person_id', $person->id)->where('status', 'waitlist')->where('role_key', (string) $automation->setting('role', 'child'))
                ->whereHas('event', fn ($q) => $q->where('event_series_id', $event->event_series_id)->where('starts_at', '<', $event->starts_at))->orderByDesc('id')->first();
            if ($old === null || Participation::query()->where('event_id', $event->id)->where('person_id', $person->id)->exists()) {
                return 'skipped';
            }
            $new = Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => $old->role_key, 'status' => 'waitlist', 'registered_at' => $old->registered_at,
                'registered_by_id' => $old->registered_by_id, 'waitlist_flags' => $old->waitlist_flags, 'waitlist_note' => $old->waitlist_note]);
            app(Registrations::class)->tell('registration_confirmation', $new);

            return 'waitlist';
        }
        if ($kind === 'register') {
            try {
                $p = app(Registrations::class)->register($event, $person, (string) $automation->setting('role', 'child'), $person->guardians()->first(), force: true);

                return 'registered: '.$p->status;
            } catch (RegistrationException $e) {
                return 'skipped: '.$e->getMessage();
            }
        }
        app(Notifier::class)->event('registrations', $item['label'].' – '.$event->title, url('/admin/people/'.$person->id));
        app(Subjects::class)->touch($automation, 'season:'.$event->id.':'.$person->id); // told once per event

        return 'team notified';
    }

    /** @return list<array{kind: string, person: Person, age: int|null}> */
    private function candidates(Automation $automation, ?Event $event): array
    {
        if ($event === null) {
            return [];
        }
        $previous = Event::query()->where('event_series_id', $event->event_series_id)->whereNotNull('event_series_id')
            ->where('starts_at', '<', $event->starts_at)->orderByDesc('starts_at')->first();
        if ($previous === null) {
            return [];
        }
        $roleKey = (string) $automation->setting('role', 'child');
        $role = $event->roles()->where('role_key', $roleKey)->first();
        $next = $event->roles()->where('role_key', (string) $automation->setting('next_role', 'junior_counsellor'))->first();
        $already = Participation::query()->where('event_id', $event->id)->whereNotIn('status', ['cancelled', 'declined'])->pluck('person_id')->all();
        $result = [];
        $people = Participation::query()->where('event_id', $previous->id)->where('role_key', $roleKey)
            ->whereIn('status', ['registered', 'confirmed', 'attended'])->whereNotIn('person_id', $already)->with('person')->get();
        $waiting = Participation::query()->where('event_id', $previous->id)->where('role_key', $roleKey)->where('status', 'waitlist')->whereNotIn('person_id', $already)->with('person')->orderBy('registered_at')->get();
        foreach ($waiting as $p) {
            if ($p->person !== null && $p->person->getAttribute('anonymised_at') === null && $role !== null && $role->allowsAge($p->person->ageAt($event->ageReferenceDate()))) {
                $result[] = ['kind' => 'waitlist', 'person' => $p->person, 'age' => $p->person->ageAt($event->ageReferenceDate())];
            }
        }
        foreach ($people as $p) {
            if ($p->person === null) {
                continue;
            }
            $age = $p->person->ageAt($event->ageReferenceDate());
            $kind = match (true) {
                $role !== null && $role->allowsAge($age) => 'register',
                $next !== null && $next->allowsAge($age) && Children::used() => 'propose', // the junior step only with children (V6)
                default => 'leaving',
            };
            if ($kind !== 'register' && app(Subjects::class)->get($automation, 'season:'.$event->id.':'.$p->person->id)['count'] > 0) {
                continue;
            }
            $result[] = ['kind' => $kind, 'person' => $p->person, 'age' => $age];
        }

        return $result;
    }
}
