<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\Engine;
use App\Support\Events\Offers;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Finance\Billing;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Offering places (RR03, WL02, N11): out of turn with a reason, to who waits, with one mail per offer.
 */
class OffersTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-10 12:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 2, 'min_age' => 8, 'max_age' => 13, 'price_cents' => 42000]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'confirms_place' => true, 'sort' => 1]);
    }

    /** The task of the cron job that ends offers; returns what it says. */
    private function cronJob(): string
    {
        $this->assertSame(0, Artisan::call('kasmin:events:status'));

        return Artisan::output();
    }

    private function child(string $name, string $born = '2016-01-01'): Person
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => $born]);
        $guardian = Person::factory()->create(['first_name' => 'Guardian '.$name, 'birth_date' => '1980-01-01']);
        $guardian->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'@example.org']);
        app(Guardianships::class)->add($child, $guardian, 'test');

        return $child;
    }

    private function join(Person $person, string $status): Participation
    {
        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => $status, 'registered_at' => now()]);
    }

    private function offer(Person $person, ?string $reason = 'Helped last year'): Participation
    {
        return app(Offers::class)->offer($this->event, $person, 'child', now()->addDays(7), $reason);
    }

    /** Why the offer is refused. */
    private function refused(Person $person, ?string $reason = 'Helped last year'): string
    {
        try {
            $this->offer($person, $reason);
        } catch (RegistrationException $e) {
            return $e->reason;
        }

        return 'offered';
    }

    private function mails(string $to): int
    {
        return OutgoingMail::query()->where('to_address', $to)->count();
    }

    public function test_an_offer_tells_the_legal_guardian_once_and_takes_the_place(): void
    {
        $ann = $this->child('Ann');
        $offer = $this->offer($ann);
        $this->assertSame(['offered', 'Helped last year'], [$offer->status, $offer->offer_reason]);
        $mail = OutgoingMail::query()->where('to_address', 'ann@example.org')->sole();
        $this->assertSame('Camp 2027: place for Ann', $mail->subject);
        $this->assertStringContainsString('Please accept or decline the place in the portal', $mail->html);
        $this->assertStringNotContainsString('Helped last year', $mail->html.$mail->text, 'the reason is internal');
        $this->assertSame(1, $this->event->roles()->sole()->bookableLeft());

        $this->assertSame('offered', $this->refused($ann), 'not a second offer');
        $this->assertSame(1, $this->mails('ann@example.org'), 'and no second mail');

        app(Registrations::class)->answerOffer($offer->refresh(), true);
        $this->assertSame('registered', $offer->refresh()->status);
        $this->assertSame('already', $this->refused($ann));
    }

    public function test_who_waits_gets_the_mail_of_the_waitlist_and_needs_no_reason(): void
    {
        $ann = $this->child('Ann');
        $this->join($ann, 'waitlist');
        $this->offer($ann, null);
        $this->assertSame('A place is free: Camp 2027 for Ann Ash', OutgoingMail::query()->where('to_address', 'ann@example.org')->sole()->subject);
        $this->assertSame('reason', $this->refused($this->child('Ben'), null), 'out of turn only with a reason');
    }

    public function test_why_somebody_gets_no_offer(): void
    {
        $this->assertSame('age', $this->refused($this->child('Old', '2012-01-01')));
        $registered = $this->child('Registered');
        $this->join($registered, 'confirmed');
        $this->assertSame('already', $this->refused($registered));
        $gone = $this->child('Gone');
        $gone->forceFill(['anonymised_at' => now()])->save();
        $this->assertSame('anonymised', $this->refused($gone));

        // Declined before: only again on purpose, with a reason.
        $declined = $this->child('Declined');
        $entry = $this->join($declined, 'declined');
        $this->assertSame('declined', $this->refused($declined, null));
        $this->assertSame('offered', $this->offer($declined)->status);
        $this->assertSame($entry->id, Participation::query()->where('person_id', $declined->id)->sole()->id);
        $this->assertSame('no_place', $this->refused($this->child('Late')), 'the two places are taken');

        foreach (['draft', 'cancelled', 'finished'] as $status) {
            $this->event->forceFill(['status' => $status])->saveQuietly();
            $this->assertSame('not_open', $this->refused($this->child('Nobody'.$status)), $status);
        }
    }

    /** The payment plan still confirms the place, also of somebody who has an offer. */
    public function test_paying_an_instalment_that_confirms_the_place_accepts_the_offer(): void
    {
        $ann = $this->child('Ann');
        $offer = $this->offer($ann);
        $installment = $this->event->installments()->sole();
        $group = app(Invoices::class)->pendingGroups($this->event->refresh(), $installment)->get(Billing::groupKey($offer->load('person', 'event')));
        $this->assertNotNull($group);
        $draft = app(Invoices::class)->draftFor($this->event, $installment, $group);
        $this->assertNotNull($draft);
        $invoice = app(Invoices::class)->issue($draft);
        $this->assertSame(10000, $invoice->total_cents);
        app(Payments::class)->record($invoice, 10000, now());
        $this->assertSame(['confirmed', null], [$offer->refresh()->status, $offer->offer_expires_at]);
    }

    public function test_an_offer_without_an_answer_ends_after_its_day(): void
    {
        $offer = $this->offer($this->child('Ann'));
        $automation = Automation::query()->where('action', 'offer_expiry')->firstOrFail();
        $plan = fn () => app(Engine::class)->preview($automation, $this->event);
        $this->assertCount(0, $plan());
        $this->travelTo(Carbon::parse('2027-01-18 08:00'));
        $items = $plan();
        $this->assertCount(1, $items);
        $this->assertSame('expired', app(Engine::class)->action($automation)->execute($automation, $items[0], $this->event));
        $this->assertSame('declined', $offer->refresh()->status);
    }

    /** The deadline of an offer works in every installation: the cron job ends it, no automation has to be switched on for that. */
    public function test_the_cron_job_ends_an_offer_after_its_day_without_any_automation_and_only_once(): void
    {
        $offer = $this->offer($this->child('Ann'));
        $open = $this->offer($this->child('Cy'), 'No deadline');
        $open->forceFill(['offer_expires_at' => null])->save();
        $waiting = app(Registrations::class)->register($this->event, $this->child('Ben'));
        $this->assertSame(0, Automation::query()->where('active', true)->whereIn('action', ['offer_expiry', 'waitlist_offer'])->count(), 'a new installation: the automations of the waitlist are off');
        $expired = fn (): int => OutgoingMail::query()->where('subject', 'Offer expired: Camp 2027')->count();

        $this->cronJob();
        $this->assertSame(['offered', 0], [$offer->refresh()->status, $expired()], 'in time: the offer stays');

        $this->travelTo(Carbon::parse('2027-01-18 08:00'));
        $this->assertStringContainsString('Expired offers: 1', $this->cronJob());
        $this->assertSame(['declined', null], [$offer->refresh()->status, $offer->offer_expires_at]);
        $this->assertSame(['waitlist', 'offered'], [$waiting->refresh()->status, $open->refresh()->status], 'nobody is offered the place by itself, and an offer without a deadline stays');
        $this->assertSame(1, AuditEvent::query()->where('action', 'participation.offer_expired')->count());
        $this->assertSame(1, $expired(), 'the family is told, with the mail there has always been for that');

        // The automation is on as well, and the cron job comes by again: nothing happens twice.
        $automation = Automation::query()->where('action', 'offer_expiry')->firstOrFail();
        $automation->update(['active' => true]);
        $this->assertSame([], app(Engine::class)->preview($automation, $this->event));
        $this->assertSame('skipped', app(Engine::class)->action($automation)->execute($automation, ['key' => 'participation:'.$offer->id, 'label' => ''], $this->event));
        $this->assertStringContainsString('Expired offers: 0', $this->cronJob());
        $this->assertSame([1, 1], [$expired(), AuditEvent::query()->where('action', 'participation.offer_expired')->count()]);
    }

    public function test_an_offer_that_cannot_be_ended_does_not_keep_the_others_waiting(): void
    {
        $broken = $this->offer($this->child('Ann'));
        $other = $this->offer($this->child('Ben'));
        Participation::updating(function (Participation $participation) use ($broken): void {
            if ($participation->is($broken) && $participation->status === 'declined') {
                throw new RuntimeException('Cannot be ended.');
            }
        });
        $this->travelTo(Carbon::parse('2027-01-18 08:00'));
        $this->assertSame(1, app(Registrations::class)->expireOffers());
        $this->assertSame(['offered', 'declined'], [$broken->refresh()->status, $other->refresh()->status]);
    }

    /** With the automation for free places on, the place goes on to who waits – whoever ended the offer. */
    public function test_a_place_freed_by_the_cron_job_goes_to_the_waitlist_when_that_automation_is_on(): void
    {
        $this->event->roles()->where('role_key', 'child')->update(['capacity' => 1]);
        $offer = $this->offer($this->child('Ann'));
        $waiting = app(Registrations::class)->register($this->event, $this->child('Ben'));
        Automation::query()->where('key', 'waitlist_offers')->firstOrFail()->update(['active' => true, 'mode' => 'automatic']);
        $this->travelTo(Carbon::parse('2027-01-18 08:00'));
        $this->cronJob();
        $this->assertSame(['declined', 'offered'], [$offer->refresh()->status, $waiting->refresh()->status]);
    }

    public function test_the_team_offers_out_of_turn_in_the_list_of_registrations(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'a@example.org'));
        $page = fn () => Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class]);
        $one = $this->child('One');
        $data = ['person_id' => $one->id, 'role_key' => 'child', 'until' => '2027-02-01', 'reason' => ''];
        $page()->mountTableAction('offer')->assertMountedActionModalSee('Please no health data.');
        $page()->callTableAction('offer', data: $data)->assertHasTableActionErrors(['reason']);
        $page()->callTableAction('offer', data: ['reason' => 'sibling'] + $data)->assertHasNoTableActionErrors()->assertNotified('A place was offered to One Ash.');
        $this->assertSame(['offered', 'sibling'], array_values(Participation::query()->where('person_id', $one->id)->sole()->only(['status', 'offer_reason'])));
        $page()->callTableAction('offer', data: ['reason' => 'again'] + $data)->assertNotified('This person already has an open offer for this event.');
    }

    /** The administrator, or somebody with a role only for one event. */
    private function actAs(string $role = 'administrator', ?Event $event = null): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id'), 'event_id' => $event?->id]);
        $this->actingAs(self::loginAddress($person, $role.'@example.org'));

        return $person;
    }

    /** @return array<string, mixed> */
    private function data(bool $moreThanFree = false): array
    {
        return ['event_id' => $this->event->id, 'role_key' => 'child', 'until' => '2027-02-01', 'reason' => 'Asked by the board'] + ($moreThanFree ? ['more_than_free' => true] : []);
    }

    public function test_the_list_of_people_offers_places_to_several_with_a_preview(): void
    {
        $this->actAs();
        $this->event->roles()->sole()->update(['capacity' => 3]);
        $registered = $this->child('Registered');
        $this->join($registered, 'registered');
        $people = [$this->child('Ann'), $this->child('Ben'), $this->child('Old', '2010-01-01'), $registered, $no = Person::factory()->create(['first_name' => 'Nomail', 'last_name' => 'Ash', 'birth_date' => '2016-01-01'])];
        $this->join($this->child('Waits'), 'waitlist');

        $page = Livewire::test(ListPeople::class)->mountTableBulkAction('offer_places', $people)
            ->assertMountedActionModalSee(['2 places are free.', 'One person is on the waitlist.', '3 people get an offer:', 'Ann Ash, Ben Ash, Nomail Ash', '2 people are left out:', 'Old Ash: age does not fit the role', 'Registered Ash: registered already',
                'Send 3 offers although only 2 places are free', 'Offer 3 places']);
        $page->setTableBulkActionData($this->data())->callMountedTableBulkAction()->assertHasTableBulkActionErrors(['more_than_free']);
        $this->assertSame(0, Participation::query()->where('status', 'offered')->count(), 'never more offers than places without the tick');

        // Fewer people: exactly the free places.
        Livewire::test(ListPeople::class)->callTableBulkAction('offer_places', [$people[0], $no, $people[2]], $this->data())->assertHasNoTableBulkActionErrors()->assertNotified('2 places offered.');
        $this->assertSame(['offered', 'offered'], Participation::query()->whereIn('person_id', [$people[0]->id, $no->id])->pluck('status')->all());
        $this->assertSame([1, 1], [$this->mails('ann@example.org'), OutgoingMail::query()->where('subject', 'like', 'Camp 2027: place for%')->count()], 'one mail, none without an address');

        // The same people again (a double click): nobody gets a second offer or mail.
        Livewire::test(ListPeople::class)->callTableBulkAction('offer_places', [$people[0], $no], $this->data());
        $this->assertSame([2, 1], [Participation::query()->where('status', 'offered')->count(), $this->mails('ann@example.org')]);

        // With the tick more offers than places.
        Livewire::test(ListPeople::class)->callTableBulkAction('offer_places', [$people[1]], $this->data(true))->assertHasNoTableBulkActionErrors();
        $this->assertSame([3, 0], [Participation::query()->where('status', 'offered')->count(), $this->event->roles()->sole()->bookableLeft()]);
    }

    public function test_places_are_offered_only_for_events_the_person_may_edit(): void
    {
        $other = Event::query()->create(['title' => 'Other camp', 'starts_at' => '2027-09-01', 'ends_at' => '2027-09-08', 'status' => 'open']);
        $other->roles()->create(['role_key' => 'child', 'name' => 'Child']);
        Event::query()->create(['title' => 'Draft camp', 'starts_at' => '2027-10-01', 'ends_at' => '2027-10-08', 'status' => 'draft']);
        $ann = $this->child('Ann');
        $this->join($ann, 'waitlist'); // the leader sees the people of this event only
        $this->actAs('leader', $this->event);
        $page = Livewire::test(ListPeople::class)->mountTableBulkAction('offer_places', [$ann]);
        $page->assertMountedActionModalSee('Camp 2027')->assertMountedActionModalDontSee(['Other camp', 'Draft camp']);
        Livewire::test(ListPeople::class)->callTableBulkAction('offer_places', [$ann], ['event_id' => $other->id] + $this->data())->assertHasTableBulkActionErrors(['event_id']);
        $this->assertSame(0, Participation::query()->where('event_id', $other->id)->count());
        Livewire::test(ListPeople::class)->callTableBulkAction('offer_places', [$ann], $this->data())->assertHasNoTableBulkActionErrors();
        $this->assertSame('offered', Participation::query()->where('person_id', $ann->id)->sole()->status, 'for the own event it works');

        // Who sees the people but may edit no event has no such action.
        Role::query()->where('key', 'auditor')->sole()->update(['permissions' => ['people' => 'view', 'events' => 'view']]);
        $this->actAs('auditor');
        Livewire::test(ListPeople::class)->assertOk()->assertTableBulkActionHidden('offer_places');
    }

    public function test_rest_and_mcp_answer_for_every_person_with_the_reason(): void
    {
        $admin = $this->actAs();
        $token = ApiToken::issue($admin, 'test', ['events:read', 'events:write'])['plain'];
        $url = '/api/v1/events/'.$this->event->public_id.'/offers';
        [$ann, $ben, $cay, $old] = [$this->child('Ann'), $this->child('Ben'), $this->child('Cay'), $this->child('Old', '2010-01-01')];
        $body = ['people' => [$cay->public_id, $old->public_id, $ann->public_id, $ben->public_id], 'role' => 'Child', 'until' => '2027-02-01', 'reason' => 'Asked by the board'];

        $this->withToken($token)->postJson($url, ['people' => [$ann->public_id, 'nobody']] + $body)->assertUnprocessable()->assertJsonValidationErrors('people.1');
        $this->withToken($token)->postJson($url, ['people' => [$ann->public_id, $ann->public_id]] + $body)->assertUnprocessable()->assertJsonValidationErrors('people.0');
        $this->withToken($token)->postJson($url, ['people' => array_fill(0, 201, 'x')] + $body)->assertUnprocessable()->assertJsonValidationErrors('people');
        $this->withToken($token)->postJson($url, ['person' => $ann->public_id, 'people' => null] + $body)->assertUnprocessable()->assertJsonValidationErrors('people');

        $preview = $this->withToken($token)->postJson($url, $body + ['dry_run' => true])->assertOk()->assertJsonPath('data.offers', 3)->assertJsonPath('data.free', 2)->assertJsonPath('data.more_than_free', true)->json('data.people');
        $this->assertSame(['would_offer', 'skipped', 'would_offer', 'would_offer'], array_column((array) $preview, 'result'));
        $this->assertSame([0, 0], [Participation::query()->count(), OutgoingMail::query()->count()]);
        $this->withToken($token)->postJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors('more_than_free');
        $this->assertSame(0, Participation::query()->count());

        $this->withToken($token)->postJson($url, ['people' => [$cay->public_id, $old->public_id, $ann->public_id]] + $body)->assertCreated()->assertJsonPath('data.offers', 2)
            ->assertJsonPath('data.people.0.result', 'offered')->assertJsonPath('data.people.0.mail', true)->assertJsonPath('data.people.0.participation.status', 'offered')
            ->assertJsonPath('data.people.1.result', 'skipped')->assertJsonPath('data.people.1.reason', 'age')->assertJsonPath('data.people.2.name', 'Ann Ash');
        $this->withToken($token)->postJson($url, ['people' => [$ann->public_id, $ben->public_id]] + $body)->assertUnprocessable()->assertJsonValidationErrors('more_than_free');
        $this->withToken($token)->postJson($url, ['people' => [$ann->public_id]] + $body)->assertOk()->assertJsonPath('data.offers', 0)->assertJsonPath('data.people.0.reason', 'offered');
        $this->withToken($token)->postJson($url, ['people' => [$ben->public_id], 'more_than_free' => true] + $body)->assertCreated()->assertJsonPath('data.offers', 1);
        $this->assertSame([1, 1, 1], [$this->mails('ann@example.org'), $this->mails('ben@example.org'), $this->mails('cay@example.org')]);
        $log = AuditEvent::query()->where('action', 'participation.offered')->get();
        $this->assertCount(3, $log);
        $this->assertStringNotContainsString('Ash', $log->toJson());
        $this->assertSame([true], $log->pluck('meta.reason_given')->unique()->values()->all());

        $this->event->update(['status' => 'draft']);
        $this->withToken($token)->postJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors('event');
    }

    public function test_an_offer_is_answered_once_and_only_in_time(): void
    {
        $this->event->roles()->update(['capacity' => 1]);
        $offer = $this->offer($this->child('Kim'));
        $answer = function (Participation $offer): string {
            try {
                return app(Registrations::class)->answerOffer($offer, true)->status;
            } catch (RegistrationException $e) {
                return $e->reason;
            }
        };
        // Two requests have read the same offer: a double click.
        [$one, $two] = [Participation::query()->findOrFail($offer->id), Participation::query()->findOrFail($offer->id)];
        $before = OutgoingMail::query()->where('kind', '!=', 'notification')->count();
        $this->assertSame(['registered', 'no_offer'], [$answer($one), $answer($two)]);
        $this->assertSame(1, OutgoingMail::query()->where('kind', '!=', 'notification')->count() - $before, 'one confirmation');

        $one->forceFill(['status' => 'cancelled'])->save();
        $late = $this->offer($this->child('Lee'));
        $read = Participation::query()->with('event', 'person')->findOrFail($late->id); // the page was opened in time
        $this->travel(8)->days();
        $this->assertSame('no_offer', $answer(Participation::query()->findOrFail($late->id)), 'the deadline counts, also before the cron job came by');
        $this->assertTrue(app(Registrations::class)->expireOffer(Participation::query()->findOrFail($late->id)));
        $this->offer($this->child('Max')); // the place is offered to the next one
        $this->assertSame('no_offer', $answer($read));
        $this->assertSame(1, Participation::query()->where('event_id', $this->event->id)->whereIn('status', EventRole::OCCUPYING)->count(), 'one place, one person');
    }

    public function test_the_cron_job_leaves_an_offer_that_was_accepted_at_the_last_moment(): void
    {
        $offer = $this->offer($this->child('Kim'));
        $read = Participation::query()->with('event', 'person')->findOrFail($offer->id);
        app(Registrations::class)->answerOffer($offer, true);
        $this->travel(8)->days();
        $this->assertFalse(app(Registrations::class)->expireOffer($read));
        $this->assertSame('registered', $offer->refresh()->status);
    }
}
