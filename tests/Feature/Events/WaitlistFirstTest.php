<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Support\Automations\Actions\WaitlistOffer;
use App\Support\Automations\Engine;
use App\Support\Events\EventCopier;
use App\Support\Events\Offers;
use App\Support\Events\PublicForms;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Who waits comes first (N11): a new registration takes a place only while nobody waits for the role and new registrations do not
 * go to the waitlist anyway (tick of the role); only the team gives a place directly. Every page and the API say the same.
 */
class WaitlistFirstTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> the first statement of each transaction that is listened to */
    private array $firstReads = [];

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->event = Event::query()->create(['title' => 'Course', 'status' => 'open', 'public_page' => true, 'starts_at' => now()->addDays(100), 'ends_at' => now()->addDays(107)]);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 2]);
    }

    private function role(): EventRole
    {
        return $this->event->roles()->where('role_key', 'child')->sole();
    }

    private function child(string $name): Person
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Example', 'birth_date' => now()->subYears(10)]);
        $guardian = Person::factory()->create(['birth_date' => now()->subYears(40)]);
        app(Guardianships::class)->add($child, self::loginAddress($guardian, strtolower($name).'@example.org'), 'test');

        return $child;
    }

    /** A legal guardian registers the child, as in the portal. */
    private function registers(string $name): Participation
    {
        $child = $this->child($name);

        return app(Registrations::class)->register($this->event, $child, 'child', $child->guardians()->firstOrFail());
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['birth_date' => now()->subYears(40)]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person, 'ada@example.org');
    }

    public function test_a_new_registration_goes_behind_who_waits_also_while_places_are_free(): void
    {
        [$one, $two] = [$this->registers('One'), $this->registers('Two')];
        $waits = $this->registers('Waits');
        $this->assertSame(['registered', 'registered', 'waitlist'], [$one->status, $two->status, $waits->status]);

        app(Registrations::class)->cancel($one);
        $this->assertSame([1, 0], [$this->role()->bookableLeft(), $this->role()->directLeft()], 'a place is free, but somebody waits');
        $new = $this->registers('New');
        $this->assertSame('waitlist', $new->status);
        $this->assertSame([1, 2], [$waits->refresh()->waitlistPosition(), $new->waitlistPosition()]);

        // The team gives the free place directly; nobody else overtakes.
        $team = app(Registrations::class)->register($this->event, $this->child('Team'), 'child');
        $this->assertSame('registered', $team->status);
        $this->assertSame('waitlist', app(Registrations::class)->register($this->event, $this->child('Full'), 'child')->status, 'no place left for the team either');

        // Nobody waits any more: the next free place goes to the next registration again.
        Participation::query()->where('status', 'waitlist')->get()->each(fn (Participation $p) => app(Registrations::class)->cancel($p));
        app(Registrations::class)->cancel($team);
        $this->assertSame(1, $this->role()->directLeft());
        $this->assertSame('registered', $this->registers('Next')->status);
    }

    public function test_somebody_skipped_waits_too_and_a_reserve_place_is_no_regular_place(): void
    {
        $this->role()->update(['reserve_places' => 1]);
        $this->assertSame('registered', $this->registers('One')->status);
        $skipped = $this->registers('Skipped');
        $this->assertSame('waitlist', $skipped->status, 'the reserve place is not given out');
        $skipped->update(['skipped_at' => now(), 'skip_reason' => 'On holiday']);
        $this->role()->update(['capacity' => 5]);
        $this->assertSame([3, 0, 1], [$this->role()->bookableLeft(), $this->role()->directLeft(), $this->role()->reserveLeft()]);
        $this->assertSame('waitlist', $this->registers('New')->status);

        app(Registrations::class)->assignReservePlace($skipped, 'Special needs');
        $this->assertSame(['registered', true], [$skipped->refresh()->status, $skipped->reserve_place]);
        $this->assertSame([3, 0], [$this->role()->bookableLeft(), $this->role()->reserveLeft()], 'the reserve place takes no regular one');
        foreach ([$skipped, $this->registers('Second')] as $entry) { // has a place already; no reserve place is left
            try {
                app(Registrations::class)->assignReservePlace($entry, 'Again');
                $this->fail('a reserve place given twice');
            } catch (RegistrationException $e) {
                $this->assertSame(__('events.errors.no_reserve'), $e->getMessage());
            }
        }
    }

    public function test_the_tick_sends_every_new_registration_to_the_waitlist(): void
    {
        $this->role()->update(['waitlist_first' => true]);
        $this->assertSame([2, 0], [$this->role()->bookableLeft(), $this->role()->directLeft()]);
        $this->assertSame('waitlist', $this->registers('One')->status);
        $this->assertSame('registered', app(Registrations::class)->register($this->event, $this->child('Team'), 'child')->status);
        $season = $this->child('Season');
        $this->assertSame('registered', app(Registrations::class)->register($this->event, $season, 'child', $season->guardians()->first(), force: true)->status, 'the team and its automations');

        $copy = app(EventCopier::class)->copy($this->event, 'Next year', now()->addYear());
        $this->assertTrue($copy->roles()->sole()->waitlist_first);
    }

    public function test_without_a_limit_of_places_the_same_rule_applies(): void
    {
        $this->role()->update(['capacity' => null]);
        $this->assertNull($this->role()->directLeft());
        $this->assertSame('registered', $this->registers('One')->status);
        $this->role()->update(['waitlist_first' => true]);
        $two = $this->registers('Two');
        $this->assertSame('waitlist', $two->status);
        $this->role()->update(['waitlist_first' => false]);
        $three = $this->registers('Three');
        $this->assertSame('waitlist', $three->status, 'behind Two');

        // Everybody who waits can get a place; afterwards registrations are direct again.
        $automation = Automation::query()->where('key', 'waitlist_offers')->sole();
        $plan = app(Engine::class)->preview($automation, $this->event);
        $this->assertSame(['participation:'.$two->id, 'participation:'.$three->id], array_column($plan, 'key'));
        foreach ($plan as $item) {
            $this->assertSame('offered', app(Engine::class)->action($automation)->execute($automation, $item, $this->event));
        }
        $this->assertNull($this->role()->directLeft());
        $this->assertSame('registered', $this->registers('Four')->status);
    }

    public function test_after_a_declined_offer_the_next_who_waits_gets_the_place_not_the_next_new_one(): void
    {
        $this->role()->update(['capacity' => 1, 'waitlist_first' => true]);
        $first = $this->registers('First');
        $second = $this->registers('Second');
        $this->role()->update(['waitlist_first' => false]);
        app(Offers::class)->offer($this->event, $first->person ?? $this->fail(), 'child', now()->addDays(5), null);
        $this->assertSame('waitlist', $this->registers('During')->status, 'the place is reserved by the offer');

        Automation::query()->where('key', 'waitlist_offers')->sole()->update(['active' => true, 'mode' => 'automatic']);
        app(Registrations::class)->answerOffer($first->refresh(), false);
        $this->assertSame(['declined', 'offered'], [$first->refresh()->status, $second->refresh()->status]);
        $this->assertSame('waitlist', $this->registers('After')->status);
        app(Registrations::class)->answerOffer($second, true);
        $this->assertSame([1, 2], [$this->role()->occupied(), $this->role()->waitlistLength()]);
    }

    public function test_every_page_the_api_and_the_calendar_say_the_same(): void
    {
        $form = PublicForm::query()->create(['slug' => 'join', 'kind' => 'event', 'title' => 'Join', 'event_id' => $this->event->id, 'role_key' => 'child', 'active' => true, 'min_age' => 0]);
        $child = $this->child('Reader');
        $guardian = $child->guardians()->firstOrFail();
        $portal = fn (string $path) => $this->actingAs($guardian)->get('/portal/children/'.$child->public_id.$path)->assertOk();
        $waitlist = 'New registrations go to the waitlist';
        $expect = function (?string $free) use ($portal, $form, $waitlist): void {
            $register = $portal('/register/'.$this->event->public_id.'/child');
            $pages = [$portal(''), $register, $this->get('/events/'.$this->event->public_id)->assertOk(), $this->get('/f/'.$form->slug)->assertOk()];
            foreach ($pages as $page) {
                $free !== null ? $page->assertSee($free)->assertDontSee($waitlist) : $page->assertSee($waitlist)->assertDontSee('Places left');
            }
            $register->assertSee($free !== null ? 'Register' : 'Join the waitlist');
            $calendar = $this->get('/calendar')->assertOk()->assertSee('Registration open');
            $free !== null ? $calendar->assertDontSee($waitlist) : $calendar->assertSee($waitlist);
            $this->getJson('/api/v1/public/events')->assertOk()->assertJsonPath('data.0.roles.0.places_left', $free !== null ? 2 : 0);
        };
        $expect('Places left: 2');
        $this->role()->update(['waitlist_first' => true]);
        $expect(null);
        $this->role()->update(['waitlist_first' => false]);
        $waits = Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $this->child('Waits')->id, 'role_key' => 'child', 'status' => 'waitlist', 'registered_at' => now()]);
        $expect(null);

        $this->actingAs($guardian)->post('/portal/children/'.$child->public_id.'/register', ['event' => $this->event->public_id, 'role' => 'child'])
            ->assertRedirect()->assertSessionHas('status', 'The registration is now on the waitlist.');
        $this->assertSame(2, Participation::query()->where('person_id', $child->id)->sole()->waitlistPosition());
        $this->assertSame(1, $waits->waitlistPosition());
    }

    public function test_the_tick_in_the_form_and_the_hint_where_the_team_registers(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(CreateEvent::class)->fillForm(['title' => 'Quest', 'status' => 'draft', 'starts_at' => '2027-09-01 09:00', 'ends_at' => '2027-09-04 16:00', 'sibling_mode' => 'none',
            'roles' => [['name' => 'Seekers', 'kind' => 'participant', 'registered_by' => 'self', 'waitlist_first' => true], ['name' => 'Cooks', 'kind' => 'team', 'registered_by' => 'admin']]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame([true, false], Event::query()->where('title', 'Quest')->sole()->roles()->get()->map(fn (EventRole $r) => $r->waitlist_first)->all());

        $page = fn () => Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])->mountTableAction('create');
        $page()->assertMountedActionModalDontSee('for a place already');
        $this->role()->update(['waitlist_first' => true]);
        $this->registers('One');
        $page()->assertMountedActionModalSee('One person waits for a place already.');
        $this->registers('Two');
        $page()->assertMountedActionModalSee('2 people wait for a place already.');
    }

    public function test_rest_takes_the_tick_and_registers_like_the_team(): void
    {
        $token = ApiToken::issue($this->admin(), 'test', ['events:read', 'events:write', 'people:read'])['plain'];
        $url = '/api/v1/events/'.$this->event->public_id;
        $this->withToken($token)->patchJson($url, ['roles' => [['name' => 'Child', 'waitlist_first' => 'maybe']]])->assertUnprocessable()->assertJsonValidationErrors('roles.0.waitlist_first');
        $this->withToken($token)->patchJson($url, ['roles' => [['name' => 'Child', 'waitlist_first' => true]]])->assertOk()
            ->assertJsonPath('data.roles.0.waitlist_first', true)->assertJsonPath('data.roles.0.bookable_left', 2)->assertJsonPath('data.roles.0.direct_left', 0);
        $this->withToken($token)->postJson($url.'/registrations', ['person' => $this->child('Rest')->public_id, 'role' => 'Child'])->assertCreated()->assertJsonPath('data.status', 'registered');
        $this->withToken($token)->patchJson($url, ['roles' => [['name' => 'Child', 'waitlist_first' => false]]])->assertOk()->assertJsonPath('data.roles.0.direct_left', 1);
    }

    /**
     * Two registrations at the same moment never take the same last place: the roles of the event are locked before the
     * transaction reads anything else – the first read without a lock fixes what a transaction of MariaDB/MySQL sees, and the places
     * would be counted as they were before the other registration.
     */
    public function test_the_lock_of_the_roles_is_the_first_read_of_every_transaction_that_gives_a_place(): void
    {
        Mail::fake();
        $form = PublicForm::query()->create(['slug' => 'join', 'kind' => 'event', 'title' => 'Join', 'event_id' => $this->event->id, 'role_key' => 'child', 'active' => true, 'min_age' => 0]);
        app(PublicForms::class)->submit($form, ['first_name' => 'Form', 'last_name' => 'Example', 'email' => 'form@example.org', 'birth_date' => now()->subYears(20)->toDateString()]);
        $submission = PublicSubmission::query()->sole();
        $child = $this->child('Portal');
        $guardian = $child->guardians()->firstOrFail();
        $waits = Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $this->child('Waits')->id, 'role_key' => 'child', 'status' => 'waitlist', 'registered_at' => now()]);
        $this->role()->update(['capacity' => 4, 'reserve_places' => 1]);

        $outermost = DB::transactionLevel() + 1; // the test itself runs in a transaction
        $open = false;
        Events::listen(TransactionBeginning::class, function () use (&$open, $outermost): void {
            $open = $open || DB::transactionLevel() === $outermost;
        });
        DB::listen(function (QueryExecuted $query) use (&$open): void {
            if ($open && ! str_starts_with(strtolower($query->sql), 'savepoint')) {
                $this->firstReads[] = strtolower($query->sql);
                $open = false;
            }
        });
        $ways = [
            'portal' => fn () => $this->actingAs($guardian)->post('/portal/children/'.$child->public_id.'/register', ['event' => $this->event->public_id, 'role' => 'child'])->assertRedirect(),
            'public form' => fn () => app(PublicForms::class)->confirm($submission),
            'team' => fn () => app(Registrations::class)->register($this->event, $this->child('Team'), 'child'),
            'offer' => fn () => app(Offers::class)->offer($this->event, $waits->person ?? $this->fail(), 'child', now()->addDay(), null),
            'reserve place' => fn () => app(Registrations::class)->assignReservePlace(Participation::query()->where('person_id', $child->id)->sole(), 'Special needs'),
        ];
        foreach ($ways as $way => $run) {
            $this->firstReads = [];
            $open = false;
            $run();
            $locks = array_values(array_filter($this->firstReads, fn (string $sql) => str_contains($sql, 'event_roles')));
            $this->assertNotSame([], $locks, $way.': no transaction begins with the roles; first reads: '.implode(' | ', $this->firstReads));
            if (DB::getDriverName() !== 'sqlite') {
                $this->assertStringContainsString('for update', $locks[0], $way);
            }
        }
        $this->assertSame([3, 1], [$this->role()->occupied(), $this->role()->waitlistLength()], 'team, offer and reserve place; the public form waits');
    }

    public function test_the_automation_offers_places_the_team_gives_only_after_an_approval(): void
    {
        $this->event->roles()->update(['waitlist_first' => true]);
        $event = $this->event->refresh();
        $this->assertSame('waitlist', $this->registers('Kim')->status);
        $automation = Automation::query()->where('key', 'waitlist_offers')->firstOrFail();
        $proposed = fn (string $mode): int => count(app(WaitlistOffer::class)->plan($automation->forceFill(['mode' => $mode]), $event));
        $this->assertSame([1, 0], [$proposed('confirm'), $proposed('automatic')]);
    }
}
