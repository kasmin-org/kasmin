<?php

namespace Tests\Support;

use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use Illuminate\Support\Carbon;

/** A camp of 2027 with three places for children, a team and a deposit, whose people come along into its copy (N11, S12). */
trait TakesOver
{
    protected Event $event;

    protected function camp(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 3, 'min_age' => 8, 'max_age' => 13, 'price_cents' => 42000, 'registered_by' => 'guardian', 'sort' => 1]);
        $this->event->roles()->create(['role_key' => 'staff', 'name' => 'Team', 'kind' => 'team', 'registered_by' => 'admin', 'sort' => 2]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'sort' => 1]);
    }

    /** @param  array<string, mixed>  $more */
    protected function join(string $name, string $born, string $status = 'registered', string $on = '2027-01-10', string $role = 'child', bool $guardian = true, array $more = []): Participation
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => $born]);
        if ($guardian) {
            $parent = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Of '.$name, 'birth_date' => '1985-01-01']);
            $parent->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'@example.org']);
            app(Guardianships::class)->add($person, $parent, 'test');
        }

        return Participation::query()->create($more + ['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => $role, 'status' => $status, 'registered_at' => Carbon::parse($on.' 10:00')]);
    }

    /** @return array<string, string> name => status, in the order of the registrations */
    protected static function statuses(Event $event): array
    {
        return $event->participations()->with('person')->orderBy('id')->get()->mapWithKeys(fn (Participation $p) => [(string) $p->person?->first_name => $p->status])->all();
    }
}
