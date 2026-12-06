<?php

namespace Tests\Feature\People;

use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Events\Registrations;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use App\Support\Settings;
use App\Support\RuntimeSettings;
use App\Support\People\EventMemberships;
use App\Support\People\MembershipOverlaps;
use App\Support\People\Memberships;
use App\Support\System\UpgradeReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Decision 4B: a membership for the duration of an event ends on the day before another membership of the person begins
 * during the event – when it is made, when the event is moved (with an audit entry), and once for older data by the update,
 * which reports the number. Other overlaps stay for the system status. 84B: when the other membership goes or begins later,
 * the cut is taken back, also while the event is running.
 */
class EventMembershipEndsBeforeNextTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'migrations/2028_02_01_000100_end_event_memberships_before_the_next.php';

    private MembershipType $member;

    private MembershipType $forEvent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Mail::fake();
        $this->member = MembershipType::query()->create(['name' => 'Member', 'pays_fee' => true, 'fee_cents' => 4000]);
        $this->forEvent = MembershipType::query()->create(['name' => 'Guest (event)', 'validity' => 'event', 'pays_fee' => true, 'fee_cents' => 500]);
    }

    private function person(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1990-01-01', 'locale' => 'en']);
    }

    private function event(string $starts, string $ends): Event
    {
        $event = Event::query()->create(['title' => 'Camp '.$starts, 'starts_at' => $starts.' 10:00', 'ends_at' => $ends.' 16:00', 'status' => 'open']);
        $event->roles()->create(['name' => 'Guests', 'registered_by' => 'self', 'capacity' => 10, 'event_membership_type_id' => $this->forEvent->id]);

        return $event;
    }

    private function register(Event $event, Person $person): Participation
    {
        return app(Registrations::class)->register($event, $person, 'guests', $person, true);
    }

    /** @return array{0: ?string, 1: ?string} */
    private function days(?Membership $membership): array
    {
        $fresh = $membership?->fresh() ?? $this->fail('no membership');
        $day = fn (mixed $value): ?string => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : null;

        return [$day($fresh->getAttribute('starts_on')), $day($fresh->getAttribute('ends_on'))];
    }

    private function cuts(Membership $membership): int
    {
        return AuditEvent::query()->where('action', 'membership.ended_before_other')->where('subject_id', $membership->id)->count();
    }

    public function test_made_for_a_registration_it_ends_the_day_before_a_membership_that_begins_during_the_event(): void
    {
        $ann = $this->person('Ann');
        $yearly = Memberships::add($ann, $this->member, '2027-07-15');
        $p = $this->register($this->event('2027-07-10', '2027-07-20'), $ann);

        $membership = EventMemberships::of($p);
        $this->assertSame(['2027-07-10', '2027-07-14'], $this->days($membership));
        $this->assertSame(1, $this->cuts($membership ?? $this->fail()));
        $this->assertSame([], MembershipOverlaps::personIds());

        // The yearly membership goes: the one for the event runs to the last day again.
        $yearly->delete();
        $this->assertSame(['2027-07-10', '2027-07-20'], $this->days(EventMemberships::of($p)));
    }

    public function test_an_event_moved_over_a_membership_that_begins_in_its_middle(): void
    {
        $ben = $this->person('Ben');
        $camp = $this->event('2027-07-10', '2027-07-20');
        $p = $this->register($camp, $ben);
        Memberships::add($ben, $this->member, '2027-09-01');
        $membership = EventMemberships::of($p) ?? $this->fail('no membership');
        $this->assertSame(['2027-07-10', '2027-07-20'], $this->days($membership));

        $camp->update(['starts_at' => '2027-08-25 10:00', 'ends_at' => '2027-09-05 16:00']);
        $this->assertSame(['2027-08-25', '2027-08-31'], $this->days($membership));
        $this->assertSame(1, $this->cuts($membership));
        $this->assertSame([], MembershipOverlaps::personIds());
        $audit = AuditEvent::query()->where('action', 'membership.ended_before_other')->sole();
        $this->assertEquals(['ends_on' => '2027-08-31', 'other' => $ben->memberships()->where('membership_type_id', $this->member->id)->value('id'), 'event' => $camp->id], $audit->meta);

        // Moved back: the days of the event again, and no new audit entry for the cut.
        $camp->update(['starts_at' => '2027-07-10 10:00', 'ends_at' => '2027-07-20 16:00']);
        $this->assertSame(['2027-07-10', '2027-07-20'], $this->days($membership));
        $this->assertSame(1, $this->cuts($membership));
    }

    public function test_another_event_at_the_same_time_cuts_the_earlier_one_and_gets_none(): void
    {
        $cleo = $this->person('Cleo');
        $course = $this->event('2027-07-12', '2027-07-14');
        $camp = $this->event('2027-07-10', '2027-07-20');
        $this->assertNotNull(EventMemberships::of($this->register($course, $cleo)));
        // The camp begins first: its membership ends the day before the one of the course.
        $this->assertSame(['2027-07-10', '2027-07-11'], $this->days(EventMemberships::of($this->register($camp, $cleo))));
        $this->assertSame([], MembershipOverlaps::personIds());
    }

    /**
     * Review after 0.61: the other membership is one for the duration of another event. When it goes (cancelled before the
     * course begins) or moves away, the membership of the camp runs to its last day again – as after a yearly one goes.
     */
    public function test_the_earlier_event_follows_when_the_membership_of_the_other_event_goes_or_moves(): void
    {
        $cleo = $this->person('Cleo');
        $course = $this->event('2027-07-12', '2027-07-14');
        $camp = $this->event('2027-07-10', '2027-07-20');
        $inCourse = $this->register($course, $cleo);
        $inCamp = $this->register($camp, $cleo);
        $this->assertSame(['2027-07-10', '2027-07-11'], $this->days(EventMemberships::of($inCamp)));

        $inCourse->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->assertNull(EventMemberships::of($inCourse));
        $this->assertSame(['2027-07-10', '2027-07-20'], $this->days(EventMemberships::of($inCamp)));

        // The course moves out of the camp: the camp runs to its last day again.
        $dan = $this->person('Dan');
        $course2 = $this->event('2027-07-12', '2027-07-14');
        $this->register($course2, $dan);
        $danInCamp = $this->register($camp, $dan);
        $this->assertSame(['2027-07-10', '2027-07-11'], $this->days(EventMemberships::of($danInCamp)));
        $course2->update(['starts_at' => '2027-08-01 10:00', 'ends_at' => '2027-08-03 16:00']);
        $this->assertSame(['2027-07-10', '2027-07-20'], $this->days(EventMemberships::of($danInCamp)));
        $this->assertSame([], MembershipOverlaps::personIds());
    }

    /**
     * 84B: the event is running already when the other membership goes or begins later – the membership for the duration runs
     * on to the last day of the event (or to the day before the membership that begins next), with an audit entry.
     */
    public function test_a_running_event_takes_back_the_cut_when_the_other_membership_goes_or_moves(): void
    {
        $ann = $this->person('Ann');
        $yearly = Memberships::add($ann, $this->member, '2027-07-15');
        $p = $this->register($this->event('2027-07-10', '2027-07-20'), $ann);
        $membership = EventMemberships::of($p) ?? $this->fail('no membership');
        $this->assertSame(['2027-07-10', '2027-07-14'], $this->days($membership));

        // During the event (day 3) the yearly membership begins later, on the 18th: the cut moves with it.
        $this->travelTo(Carbon::parse('2027-07-12 09:00'));
        $yearly->update(['starts_on' => '2027-07-18']);
        $this->assertSame(['2027-07-10', '2027-07-17'], $this->days($membership));
        $this->assertSame(2, $this->cuts($membership), 'the new cut has its own entry');

        // Then it goes altogether: to the last day of the event.
        $yearly->delete();
        $this->assertSame(['2027-07-10', '2027-07-20'], $this->days($membership));
        $back = AuditEvent::query()->where('action', 'membership.cut_taken_back')->where('subject_id', $membership->id)->orderBy('id')->get();
        $this->assertCount(2, $back);
        $this->assertEquals(['ends_on' => '2027-07-20', 'was' => '2027-07-17', 'event' => $p->event_id], $back->last()?->meta);
    }

    /** 84B: a yearly membership added while the event runs ends it (change of the type); when it goes again, the cut goes too. */
    public function test_a_yearly_membership_added_and_removed_during_the_running_event(): void
    {
        $eli = $this->person('Eli');
        $p = $this->register($this->event('2027-07-10', '2027-07-20'), $eli);
        $membership = EventMemberships::of($p) ?? $this->fail('no membership');
        $this->travelTo(Carbon::parse('2027-07-12 09:00'));
        $yearly = Memberships::add($eli, $this->member, '2027-07-12');
        $this->assertSame(['2027-07-10', '2027-07-11'], $this->days($membership));

        $yearly->delete(); // e.g. entered by mistake
        $this->assertSame(['2027-07-10', '2027-07-20'], $this->days($membership));
        $this->assertSame(1, AuditEvent::query()->where('action', 'membership.cut_taken_back')->where('subject_id', $membership->id)->count());
    }

    /**
     * Review before 0.65 (84B): "running" means up to the end of the event in the local time zone – an event that ends at 00:30 in
     * Vienna on its last day still runs at 00:10, although the end is on the day before in UTC.
     */
    public function test_review_065_an_event_ending_after_local_midnight_still_takes_back_the_cut(): void
    {
        Settings::set('timezone', 'Europe/Vienna');
        RuntimeSettings::apply();
        $fay = $this->person('Fay');
        $yearly = Memberships::add($fay, $this->member, '2027-07-20');
        $event = Event::query()->create(['title' => 'Night camp', 'starts_at' => LocalTime::parse('2027-07-10 10:00'), 'ends_at' => LocalTime::parse('2027-07-20 00:30'), 'status' => 'open']);
        $event->roles()->create(['name' => 'Guests', 'registered_by' => 'self', 'capacity' => 10, 'event_membership_type_id' => $this->forEvent->id]);
        $p = $this->register($event, $fay);
        $membership = EventMemberships::of($p) ?? $this->fail('no membership');
        $this->assertSame(['2027-07-10', '2027-07-19'], $this->days($membership), 'cut before the yearly membership');

        $this->travelTo(Carbon::parse('2027-07-19 22:10', 'UTC')); // 00:10 in Vienna on the last day, 20 minutes before the end
        $yearly->delete();
        $this->assertSame(['2027-07-10', '2027-07-20'], $this->days($membership));
        $this->assertSame(1, AuditEvent::query()->where('action', 'membership.cut_taken_back')->where('subject_id', $membership->id)->count());
    }

    /** 84B: only a cut is taken back – not an end set by hand, not a cancellation, not an event that is over. */
    public function test_a_running_event_keeps_an_end_that_was_no_cut(): void
    {
        // Ended by hand by an administrator during the event, then the other membership goes: stays.
        $ben = $this->person('Ben');
        $yearly = Memberships::add($ben, $this->member, '2027-07-15');
        $p = $this->register($this->event('2027-07-10', '2027-07-20'), $ben);
        $membership = EventMemberships::of($p) ?? $this->fail('no membership');
        $this->travelTo(Carbon::parse('2027-07-12 09:00'));
        $membership->update(['ends_on' => '2027-07-12']);
        $yearly->delete();
        $this->assertSame(['2027-07-10', '2027-07-12'], $this->days($membership));

        // Cancelled during the event: the membership ended that day and stays so.
        $cleo = $this->person('Cleo');
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        $other = Memberships::add($cleo, $this->member, '2027-07-15');
        $q = $this->register($this->event('2027-07-10', '2027-07-20'), $cleo);
        $this->travelTo(Carbon::parse('2027-07-12 09:00'));
        $q->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $cancelled = EventMemberships::of($q) ?? $this->fail('no membership');
        $this->assertSame('2027-07-12', $this->days($cancelled)[1]);
        $other->delete();
        $this->assertSame(['2027-07-10', '2027-07-12'], $this->days($cancelled));

        // An event that is over keeps its cut (the membership history is not changed afterwards).
        $dan = $this->person('Dan');
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        $later = Memberships::add($dan, $this->member, '2027-07-15');
        $r = $this->register($this->event('2027-07-10', '2027-07-20'), $dan);
        $this->travelTo(Carbon::parse('2027-07-25 09:00'));
        $later->delete();
        $this->assertSame(['2027-07-10', '2027-07-14'], $this->days(EventMemberships::of($r)));
        $this->assertSame(0, AuditEvent::query()->where('action', 'membership.cut_taken_back')->count());
    }

    public function test_the_update_ends_older_overlaps_of_this_kind_and_reports_them(): void
    {
        app()->setLocale('en');
        $migration = require database_path(self::MIGRATION);
        $this->assertTrue(is_object($migration) && method_exists($migration, 'up'));
        $migration->up();
        $this->assertSame([], UpgradeReport::pull(), 'nothing to do on a new installation');

        // As older versions left them: an event moved over a yearly membership that begins in its middle.
        $dana = $this->person('Dana');
        $camp = $this->event('2027-07-10', '2027-07-20');
        $p = Participation::withoutEvents(fn () => Participation::query()->create(['event_id' => $camp->id, 'person_id' => $dana->id, 'role_key' => 'guests', 'status' => 'registered', 'registered_at' => now()]));
        $forEvent = Membership::withoutEvents(fn () => Membership::query()->create(['person_id' => $dana->id, 'membership_type_id' => $this->forEvent->id, 'participation_id' => $p->id,
            'starts_on' => '2027-07-10', 'ends_on' => '2027-07-20', 'joining_fee_cents' => 0]));
        Membership::withoutEvents(fn () => Membership::query()->create(['person_id' => $dana->id, 'membership_type_id' => $this->member->id, 'starts_on' => '2027-07-15', 'joining_fee_cents' => 0]));
        // Another kind of overlap stays for the system status: two yearly memberships.
        $eli = $this->person('Eli');
        Membership::withoutEvents(fn () => Membership::query()->create(['person_id' => $eli->id, 'membership_type_id' => $this->member->id, 'starts_on' => '2020-01-01', 'joining_fee_cents' => 0]));
        $honorary = MembershipType::query()->create(['name' => 'Honorary member']);
        Membership::withoutEvents(fn () => Membership::query()->create(['person_id' => $eli->id, 'membership_type_id' => $honorary->id, 'starts_on' => '2024-01-01', 'joining_fee_cents' => 0]));
        $this->assertSame([$dana->id, $eli->id], MembershipOverlaps::personIds());

        $migration->up();
        $this->assertSame(['2027-07-10', '2027-07-14'], $this->days($forEvent));
        $this->assertSame(1, $this->cuts($forEvent));
        $this->assertSame([__('system.upgrade_report.event_memberships_ended_before_other', ['count' => 1])], UpgradeReport::pull());
        $this->assertSame([$eli->id], MembershipOverlaps::personIds());

        $migration->up(); // a second run finds nothing
        $this->assertSame([], UpgradeReport::pull());
        $this->assertSame(1, $this->cuts($forEvent));
    }
}
