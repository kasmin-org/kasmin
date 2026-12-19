<?php

namespace Tests\Feature\Events;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Automations\Actions\WaitlistOffer;
use App\Support\Automations\Actions\WaitlistPositions;
use App\Support\Automations\Engine;
use App\Support\Events\Registrations;
use App\Support\Events\TakeOver;
use App\Support\Events\Waitlist;
use App\Support\Privacy\Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\TakesOver;
use Tests\TestCase;

/**
 * N11 (S12): the participants of an event come along into its copy – by the places there are, quietly, all or nothing.
 */
class TakeOverTest extends TestCase
{
    use RefreshDatabase;
    use TakesOver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->camp();
    }

    /** @return list<int> every registration of the event, whatever its status */
    private function everybody(): array
    {
        return array_values($this->event->participations()->get()->map(fn (Participation $p): int => $p->id)->all());
    }

    private static function day(string $day = '2028-07-30'): Carbon
    {
        return Carbon::parse($day);
    }

    /**
     * @param  list<int>|null  $chosen
     * @return array<string, array{0: string|null, 1: string|null}> name => what happens and why not
     */
    private function plan(?array $chosen = null, string $role = 'child'): array
    {
        $part = collect(app(TakeOver::class)->plan($this->event, self::day(), $chosen))->first(fn (array $p) => $p['role']->role_key === $role);

        return collect($part['entries'] ?? [])->mapWithKeys(fn (array $e) => [$e['person']->first_name => [$e['result'], $e['reason']]])->all();
    }

    public function test_the_preview_says_who_comes_along_and_why_somebody_does_not(): void
    {
        $this->join('Fits', '2017-01-01');
        $this->join('Old', '2014-07-30', on: '2027-01-01');
        $this->join('Young', '2021-01-01', on: '2027-01-02');
        $this->join('Nobody', '2017-01-01', on: '2027-01-03', guardian: false);
        $this->join('Leaving', '2017-01-01', on: '2027-01-04');
        $this->join('Cancelled', '2017-01-01', 'cancelled');
        $this->join('Absent', '2017-01-01', 'no_show');
        $leaving = Person::query()->where('first_name', 'Leaving')->sole();
        app(Privacy::class)->requestDeletion($leaving, 'portal');
        $this->join('Cook', '1990-01-01', role: 'staff', guardian: false);
        $this->join('Gone', '2017-01-01', on: '2027-01-05');
        $gone = Person::query()->where('first_name', 'Gone')->sole();
        app(Privacy::class)->anonymise($gone, 'test');
        $anonymous = $gone->refresh()->first_name;
        $before = [Event::query()->count(), Participation::query()->count(), OutgoingMail::query()->count()];

        $plan = $this->plan();
        $this->assertSame([null, 'anonymised'], $plan[$anonymous] ?? null);
        $this->assertSame(['Old' => [null, 'too_old'], 'Young' => [null, 'too_young'], 'Nobody' => [null, 'no_guardian'], 'Leaving' => [null, 'deletion'], 'Fits' => ['place', null]],
            array_diff_key($plan, [$anonymous => true]), 'the age on the first day of the new event: Old is 14 exactly then');
        $this->assertSame(['Cook' => ['place', null]], $this->plan(role: 'staff'));
        $this->assertSame($before, [Event::query()->count(), Participation::query()->count(), OutgoingMail::query()->count()], 'a preview changes nothing');
    }

    public function test_the_places_go_to_who_registered_first_and_who_waited_keeps_the_date(): void
    {
        foreach (['Ann' => '2027-01-04', 'Ben' => '2027-01-02', 'Cat' => '2027-01-03', 'Dan' => '2027-01-05'] as $name => $on) {
            $this->join($name, '2017-01-01', on: $on);
        }
        $this->join('Wes', '2017-01-01', 'waitlist', '2027-01-20');
        $this->join('Wyn', '2017-01-01', 'waitlist', '2027-01-30', more: ['priority' => true, 'waitlist_note' => 'Helps every year']);
        $this->assertSame(['Ben' => ['place', null], 'Cat' => ['place', null], 'Ann' => ['place', null], 'Dan' => ['waitlist', null], 'Wyn' => ['waitlist', null], 'Wes' => ['waitlist', null]], $this->plan());

        $done = app(TakeOver::class)->copy($this->event, 'Camp 2028', self::day(), $this->everybody());
        $new = $done['event'];
        $this->assertSame([3, 3, 0], [$done['places'], $done['waitlist'], $done['mails']]);
        $this->assertSame(['Ben' => 'registered', 'Cat' => 'registered', 'Ann' => 'registered', 'Dan' => 'waitlist', 'Wyn' => 'waitlist', 'Wes' => 'waitlist'], self::statuses($new));
        $role = $new->roles()->where('role_key', 'child')->sole();
        $this->assertSame([3, 0], [$role->occupied(), $role->bookableLeft()], 'never more places than there are');
        // The fixed order of every waitlist: priority, then the date – who waited since last year is before who found no place today.
        $this->assertSame(['Wyn', 'Wes', 'Dan'], array_map(fn (array $place) => $place['entry']->person?->first_name, app(Waitlist::class)->ofEvent($new, 'child')));
        $wyn = $new->participations()->whereRelation('person', 'first_name', 'Wyn')->sole();
        $this->assertSame(['2027-01-30', true, 'Helps every year'], [$wyn->registered_at->toDateString(), $wyn->priority, $wyn->waitlist_note]);
        $this->assertSame('2027-03-01', $new->participations()->whereRelation('person', 'first_name', 'Dan')->sole()->registered_at->toDateString());
    }

    public function test_too_old_only_when_chosen_and_whoever_may_not_never(): void
    {
        $fits = $this->join('Fits', '2017-01-01');
        $old = $this->join('Old', '2013-01-01');
        $nobody = $this->join('Nobody', '2017-01-01', guardian: false);
        $cancelled = $this->join('Cancelled', '2017-01-01', 'cancelled');
        $other = Event::query()->create(['title' => 'Other', 'starts_at' => '2027-05-01 09:00', 'ends_at' => '2027-05-02 16:00']);
        $foreign = Participation::query()->create(['event_id' => $other->id, 'person_id' => Person::factory()->create(['birth_date' => '2017-01-01'])->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $done = app(TakeOver::class)->copy($this->event, 'Camp 2028', self::day(), [$old->id, $nobody->id, $cancelled->id, $foreign->id]);
        $this->assertSame(['Old' => 'registered'], self::statuses($done['event']), 'Fits was not chosen, the others may not or are not of this event');
        $this->assertSame('registered', $fits->refresh()->status, 'nothing changes in the old event');
    }

    /** No mail, no invoice, no automation – unless the confirmation is asked for; then one mail per person, with the status. */
    public function test_nothing_goes_out_that_nobody_asked_for(): void
    {
        $ann = $this->join('Ann', '2017-01-01', more: ['price_cents' => 5000, 'price_reason' => 'Reduced']);
        $this->join('Wes', '2017-01-01', 'waitlist');
        Automation::query()->create(['key' => 'on_registration', 'name' => 'Mail at once', 'action' => 'custom', 'trigger' => 'on_status', 'trigger_config' => ['statuses' => ['registered', 'waitlist']],
            'config' => ['target' => ['source' => 'subject'], 'steps' => [['type' => 'send_mail', 'template' => 'event_information', 'to' => 'guardians']]], 'mode' => 'automatic', 'active' => true]);
        Automation::query()->update(['active' => true]);
        $chosen = $this->everybody();
        $mails = OutgoingMail::query()->count();
        $new = app(TakeOver::class)->copy($this->event, 'Camp 2028', self::day(), $chosen)['event'];
        $this->assertSame([$mails, 0], [OutgoingMail::query()->count(), Invoice::query()->count()]);
        $this->assertNull($new->participations()->where('person_id', $ann->person_id)->sole()->price_cents, 'the price of the new event, no reduced place');

        $done = app(TakeOver::class)->copy($this->event, 'Camp 2029', self::day('2029-07-29'), $chosen, confirm: true);
        $this->assertSame(2, $done['mails']);
        $this->assertEqualsCanonicalizing(['ann@example.org', 'wes@example.org'], OutgoingMail::query()->where('subject', 'like', '%Camp 2029%')->pluck('to_address')->all());
        $this->assertSame(0, Invoice::query()->count());
    }

    /** What the team prepares in a draft is told to nobody: not by the automations of the waitlist, not in the portal. */
    public function test_a_draft_stays_quiet_until_it_is_announced(): void
    {
        $this->join('Wes', '2017-01-01', 'waitlist', '2027-01-20');
        $ann = $this->join('Ann', '2017-01-01');
        $new = app(TakeOver::class)->copy($this->event, 'Camp 2028', self::day(), $this->everybody())['event'];
        $this->assertSame('draft', $new->status);
        $positions = Automation::query()->where('action', 'waitlist_positions')->firstOrFail();
        $offers = Automation::query()->where('action', 'waitlist_offer')->firstOrFail();
        $new->participations()->where('status', 'waitlist')->update(['notified_position' => 5]);
        $this->assertSame([], app(WaitlistPositions::class)->plan($positions, $new));
        $this->assertSame([], app(WaitlistOffer::class)->plan($offers, $new));
        app(Engine::class)->placeFreed($new);

        $guardian = $ann->person?->guardians()->first() ?? $this->fail();
        $this->actingAs(self::loginAddress($guardian->id, 'ann@example.org'));
        $child = route('portal.child', $ann->person->public_id);
        $this->get(route('portal'))->assertOk()->assertSee('Camp 2027')->assertDontSee('Camp 2028');
        $this->get($child)->assertOk()->assertSee('Camp 2027')->assertDontSee('Camp 2028');
        // Who is told by mail finds it in the portal, also in a draft.
        app(TakeOver::class)->copy($this->event, 'Camp 2029', self::day('2029-07-29'), $this->everybody(), confirm: true);
        $this->get($child)->assertOk()->assertSee('Camp 2029')->assertDontSee('Camp 2028');
        $new->update(['status' => 'announced']);
        $this->get(route('portal'))->assertOk()->assertSee('Camp 2028');
        $this->get($child)->assertOk()->assertSee('Camp 2028');
        $this->assertCount(1, app(WaitlistPositions::class)->plan($positions, $new));
        $this->assertCount(1, app(WaitlistOffer::class)->plan($offers, $new->refresh()));
    }

    public function test_pressed_twice_the_copy_is_made_once_and_a_failure_leaves_nothing(): void
    {
        $this->join('Ann', '2017-01-01');
        $chosen = $this->everybody();
        $first = app(TakeOver::class)->copy($this->event, 'Camp 2028', self::day(), $chosen, once: 'abc');
        $second = app(TakeOver::class)->copy($this->event, 'Camp 2028', self::day(), $chosen, once: 'abc');
        $this->assertTrue($first['event']->is($second['event']));
        $this->assertSame([2, 1], [Event::query()->count(), $first['event']->participations()->count()]);

        $this->mock(Registrations::class)->shouldReceive('mailConfirmation')->andThrow(new \RuntimeException('mail'));
        try {
            app(TakeOver::class)->copy($this->event, 'Camp 2029', self::day('2029-07-29'), $chosen, confirm: true);
            $this->fail('the failure is told');
        } catch (\RuntimeException $e) {
            $this->assertSame('mail', $e->getMessage());
        }
        $this->assertSame([2, 2], [Event::query()->count(), Participation::query()->count()], 'all or nothing');
    }

    /** What somebody registered for itself stays hidden from its legal guardians (PE05a), also in the next event. */
    public function test_an_own_registration_stays_its_own(): void
    {
        $sam = $this->join('Sam', '2017-01-01');
        $sam->update(['registered_by_id' => $sam->person_id]);
        $ann = $this->join('Ann', '2017-01-01');
        $ann->update(['registered_by_id' => $ann->person?->guardians()->value('people.id')]);
        $new = app(TakeOver::class)->copy($this->event, 'Camp 2028', self::day(), [$sam->id, $ann->id])['event'];
        $this->assertTrue($new->participations()->where('person_id', $sam->person_id)->sole()->isOwn());
        $this->assertNull($new->participations()->where('person_id', $ann->person_id)->sole()->registered_by_id, 'registered by the team');
    }

    /** A web host gives a request 30 seconds: what is the same for everybody is loaded once, however many people come along. */
    public function test_many_people_need_few_queries_each(): void
    {
        $this->event->roles()->where('role_key', 'child')->update(['capacity' => 100]);
        $queries = function (int $people): int {
            foreach (range(1, $people) as $n) {
                $this->join('Kid '.$people.'-'.$n, '2017-01-01');
            }
            $chosen = array_slice($this->everybody(), 0, $people);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertSame($people, app(TakeOver::class)->copy($this->event, 'Camp 2028', self::day(), $chosen, confirm: true)['mails']);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        [$few, $many] = [$queries(3), $queries(13)];
        $this->assertLessThanOrEqual(22, ($many - $few) / 10, 'queries for each person, with the confirmation');
        $this->assertSame('0', ini_get('max_execution_time'), 'a process without a limit (cron, command line) gets none');
    }
}
