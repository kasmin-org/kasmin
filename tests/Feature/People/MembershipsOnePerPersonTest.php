<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\MembershipsRelationManager;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Events\Registrations;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\EventMemberships;
use App\Support\People\MembershipOverlaps;
use App\Support\People\Memberships;
use App\Support\Settings;
use App\Support\System\SystemNotifications;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 02b (review 0.50 / 3B): at most one membership per person on any day, whatever its type. A change of the type ends the
 * running membership the day before; everything else that would overlap is refused. The same rules for the admin interface,
 * REST, MCP, the import and the application forms; memberships for the duration of an event only for non-members, as before.
 * Overlaps from before are listed on the system status page, never changed.
 */
class MembershipsOnePerPersonTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $member;

    private MembershipType $honorary;

    private MembershipType $forEvent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        MembershipType::query()->whereIn('key', ['supporting', 'honorary'])->delete(); // N10: of the standard content; these tests make their own
        Mail::fake();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->member = MembershipType::query()->create(['name' => 'Member', 'pays_fee' => true, 'fee_cents' => 4000]);
        $this->honorary = MembershipType::query()->create(['name' => 'Honorary member', 'pays_fee' => false]);
        $this->forEvent = MembershipType::query()->create(['name' => 'Guest (event)', 'validity' => 'event', 'pays_fee' => true, 'fee_cents' => 500]);
    }

    private function person(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1990-01-01', 'locale' => 'en']);
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Office', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($person->id, 'office@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function days(Membership $membership): array
    {
        $fresh = $membership->fresh() ?? $membership;

        return [$fresh->getAttribute('starts_on')?->toDateString(), $fresh->getAttribute('ends_on')?->toDateString()];
    }

    /** A day as the messages show it (the short date of the language). */
    private function day(string $date): string
    {
        return Carbon::parse($date)->isoFormat('L');
    }

    /** The message of a refused change. */
    private function refused(\Closure $change): string
    {
        try {
            $change();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }
        $this->fail('Not refused.');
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

    public function test_a_change_of_the_type_ends_the_running_membership_the_day_before(): void
    {
        $ann = $this->person('Ann');
        $old = Memberships::add($ann, $this->member, '2020-01-01');

        $new = Memberships::add($ann, $this->honorary, '2027-04-01');
        $this->assertSame(['2020-01-01', '2027-03-31'], $this->days($old));
        $this->assertSame(['2027-04-01', null], $this->days($new));
        $this->assertSame([$old->id], array_map(fn (Membership $m) => $m->id, $new->replaced));
        $new->refresh(); // nothing but a property: refresh() and toArray() know nothing of it
        $this->assertArrayNotHasKey('replaced', $new->toArray());
        $this->assertSame('running', Memberships::status($old->fresh() ?? $old), 'until the end of 31 March');
        $this->assertSame('ended', Memberships::status($old->fresh() ?? $old, Carbon::parse('2027-04-01')));
        $this->assertTrue(AuditEvent::query()->where('action', 'membership.type_changed')->where('subject_id', $old->id)->exists());

        // A membership that ends later (notice given) ends earlier as well; one that ended before stays as it is.
        $ben = $this->person('Ben');
        $past = Memberships::add($ben, $this->honorary, '2010-01-01', '2015-12-31');
        $notice = Memberships::add($ben, $this->honorary, '2020-01-01', '2027-12-31');
        Memberships::add($ben, $this->member, '2027-06-01');
        $this->assertSame(['2020-01-01', '2027-05-31'], $this->days($notice));
        $this->assertSame(['2010-01-01', '2015-12-31'], $this->days($past));
    }

    public function test_everything_else_that_would_overlap_is_refused_and_nothing_changes(): void
    {
        $ann = $this->person('Ann');
        $member = Memberships::add($ann, $this->member, '2020-01-01');
        // The same type again: as before.
        $this->assertSame(__('memberships.overlap'), $this->refused(fn () => Memberships::add($ann, $this->member, '2027-06-01')));
        // The running one began on the same first day: it cannot end the day before it began.
        $this->assertStringContainsString('Member from '.$this->day('2020-01-01').' to open', $this->refused(fn () => Memberships::add($ann, $this->honorary, '2020-01-01')));
        // Before the running one began.
        $this->refused(fn () => Memberships::add($ann, $this->honorary, '2019-01-01', '2020-06-30'));
        $this->assertSame(['2020-01-01', null], $this->days($member));

        // A membership that begins later is never ended by itself.
        $ben = $this->person('Ben');
        $later = Memberships::add($ben, $this->member, '2027-09-01');
        $this->assertStringContainsString('Member from '.$this->day('2027-09-01').' to open', $this->refused(fn () => Memberships::add($ben, $this->honorary, '2027-04-01')));
        $this->assertSame(1, $ben->memberships()->count());
        // Before it, with a last day: fine.
        Memberships::add($ben, $this->honorary, '2027-04-01', '2027-08-31');

        // Correcting the days ends nothing: refused.
        $honorary = $ben->memberships()->where('membership_type_id', $this->honorary->id)->sole();
        $this->refused(fn () => Memberships::change($honorary, '2027-04-01', '2027-09-15'));
        $this->refused(fn () => Memberships::change($honorary, '2027-04-01', null));
        $this->assertSame(['2027-04-01', '2027-08-31'], $this->days($honorary));
        $this->assertSame(['2027-09-01', null], $this->days($later));
        $this->assertSame([], MembershipOverlaps::personIds());
    }

    public function test_a_membership_for_the_duration_of_an_event_only_for_non_members_and_never_at_the_same_time(): void
    {
        // A yearly membership that covers the first day of an event that has not begun: the person needs none for the event.
        $ann = $this->person('Ann');
        $camp = $this->event('2027-07-10', '2027-07-20');
        $p = $this->register($camp, $ann);
        $this->assertNotNull(EventMemberships::of($p));
        Memberships::add($ann, $this->member, '2027-05-01');
        $this->assertNull(EventMemberships::of($p), 'deleted, as before');
        $this->assertSame([], MembershipOverlaps::personIds());

        // A yearly membership that begins during the event (it has begun): the one for the event ends the day before.
        $ben = $this->person('Ben');
        $q = $this->register($camp, $ben);
        $this->travelTo(Carbon::parse('2027-07-12 10:00'));
        $new = Memberships::add($ben, $this->member, '2027-07-15');
        $this->assertSame(['2027-07-10', '2027-07-14'], $this->days(EventMemberships::of($q) ?? $this->fail('gone')));
        $this->assertSame(['2027-07-15', null], $this->days($new));

        // Two events at the same time, with different types for their duration: one membership (the fee is still charged).
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        $other = MembershipType::query()->create(['name' => 'Course guest (event)', 'validity' => 'event']);
        $course = Event::query()->create(['title' => 'Course', 'starts_at' => '2027-07-12 10:00', 'ends_at' => '2027-07-14 16:00', 'status' => 'open']);
        $course->roles()->create(['name' => 'Guests', 'registered_by' => 'self', 'capacity' => 10, 'event_membership_type_id' => $other->id]);
        $cleo = $this->person('Cleo');
        $this->assertNotNull(EventMemberships::of($this->register($camp, $cleo)));
        $this->assertNull(EventMemberships::of($this->register($course, $cleo)));
        $this->assertSame(1, $cleo->memberships()->count());

        // By hand never (as before).
        $this->assertSame(__('event_memberships.by_registration_only'), $this->refused(fn () => Memberships::add($cleo, $this->forEvent, '2027-08-01')));
    }

    public function test_an_event_moved_into_a_membership_drops_its_membership_for_the_duration(): void
    {
        $ann = $this->person('Ann');
        $camp = $this->event('2027-07-10', '2027-07-20');
        $p = $this->register($camp, $ann);
        Memberships::add($ann, $this->member, '2027-09-01');
        $this->assertNotNull(EventMemberships::of($p));

        $camp->update(['starts_at' => '2027-09-10 10:00', 'ends_at' => '2027-09-20 16:00']);
        $this->assertNull(EventMemberships::of($p), 'a member on the new first day needs none');
        $this->assertSame([], MembershipOverlaps::personIds());
    }

    public function test_the_person_page_says_which_membership_ended(): void
    {
        $this->admin();
        $ann = $this->person('Ann');
        $old = Memberships::add($ann, $this->member, '2020-01-01');
        $page = ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class];

        Livewire::test(MembershipsRelationManager::class, $page)->assertOk()
            ->callTableAction('create', data: ['membership_type_id' => $this->honorary->id, 'starts_on' => '2027-04-01'])
            ->assertHasNoTableActionErrors()->assertNotified(__('memberships.type_changed', ['type' => 'Member', 'date' => $this->day('2027-03-31')]));
        $this->assertSame(['2020-01-01', '2027-03-31'], $this->days($old));
        // A refusal is a message; nothing changes.
        Livewire::test(MembershipsRelationManager::class, $page)->callTableAction('create', data: ['membership_type_id' => $this->member->id, 'starts_on' => '2027-04-01'])
            ->assertNotified((string) __('memberships.overlap_other', ['type' => 'Honorary member', 'from' => $this->day('2027-04-01'), 'until' => 'open']));
        $this->assertSame(2, $ann->memberships()->count());
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function mcp(string $token, string $name, array $arguments): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]]);
    }

    public function test_rest_and_mcp_follow_the_same_rules(): void
    {
        $admin = $this->admin();
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($admin, 'test', ['people:read', 'people:write'], true)['plain'];
        $ann = $this->person('Ann');
        $url = '/api/v1/people/'.$ann->public_id.'/memberships';

        $this->withToken($token)->postJson($url, ['type' => 'Member', 'starts_on' => '2020-01-01'])->assertCreated();
        // A change of the type: the answer lists the old membership with its new last day.
        $this->withToken($token)->postJson($url, ['type' => 'Honorary member', 'starts_on' => '2027-04-01'])->assertCreated()
            ->assertJsonPath('data.0.name', 'Honorary member')->assertJsonPath('data.0.ends_on', null)
            ->assertJsonPath('data.1.name', 'Member')->assertJsonPath('data.1.ends_on', '2027-03-31');
        // The same type again, and a membership on the first day of another one.
        $this->withToken($token)->postJson($url, ['type' => 'Member', 'starts_on' => '2027-02-01'])->assertUnprocessable()->assertJsonPath('errors.type.0', __('memberships.overlap'));
        $this->withToken($token)->postJson($url, ['type' => 'Member', 'starts_on' => '2027-04-01'])->assertUnprocessable()
            ->assertJsonPath('errors.type.0', __('memberships.overlap_other', ['type' => 'Honorary member', 'from' => $this->day('2027-04-01'), 'until' => 'open']));
        $old = $ann->memberships()->where('membership_type_id', $this->member->id)->sole();
        $this->withToken($token)->patchJson("$url/{$old->id}", ['ends_on' => null])->assertUnprocessable()->assertJsonValidationErrors('type');

        // MCP passes the same calls through: the same change and the same refusal.
        $ben = $this->person('Ben');
        Memberships::add($ben, $this->member, '2020-01-01');
        $answer = $this->mcp($token, 'add_membership', ['person' => $ben->public_id, 'type' => 'Honorary member', 'starts_on' => '2027-04-01'])->assertOk();
        $this->assertFalse((bool) $answer->json('result.isError'), (string) $answer->json('result.content.0.text'));
        $this->assertSame('2027-03-31', $ben->memberships()->where('membership_type_id', $this->member->id)->sole()->getAttribute('ends_on')?->toDateString());
        $refused = $this->mcp($token, 'add_membership', ['person' => $ben->public_id, 'type' => 'Member', 'starts_on' => '2027-04-01'])->assertOk();
        $this->assertTrue((bool) $refused->json('result.isError'));
        $this->assertStringContainsString('HTTP 422', (string) $refused->json('result.content.0.text'));
        $this->assertSame(2, $ben->memberships()->count());
    }

    public function test_the_import_changes_the_type_reports_a_conflict_and_rolls_back(): void
    {
        $row = ['first_name' => 'Ann', 'last_name' => 'Example', 'birth_date' => '1990-01-01'];
        $importer = app(PeopleImporter::class);
        $importer->import([$row + ['membership_type' => 'Member', 'membership_start' => '2020-01-01']], 'test');
        $ann = Person::query()->where('first_name', 'Ann')->sole();
        $old = $ann->memberships()->sole();

        $batch = $importer->import([$row + ['membership_type' => 'Honorary member', 'membership_start' => '2027-04-01']], 'test');
        $this->assertSame(['2020-01-01', '2027-03-31'], $this->days($old));
        $this->assertSame(2, $ann->memberships()->count());
        $this->assertSame([], (array) ($batch->stats['errors'] ?? []));
        // The rollback deletes the new membership and lets the old one run again.
        $this->travel(1)->minutes();
        $importer->rollback($batch);
        $this->assertSame(['2020-01-01', null], $this->days($old));
        $this->assertSame(1, $ann->memberships()->count());

        // A conflict is a message of the row; the person is imported all the same.
        $ben = ['first_name' => 'Ben', 'last_name' => 'Example', 'birth_date' => '1991-01-01'];
        $importer->import([$ben + ['membership_type' => 'Member', 'membership_start' => '2027-09-01']], 'test');
        $batch = $importer->import([$ben + ['membership_type' => 'Honorary member', 'membership_start' => '2027-04-01', 'city' => 'Lakeside']], 'test');
        $errors = (array) ($batch->stats['errors'] ?? []);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('membership_type Honorary member: The person has the membership Member', implode(' ', (array) ($errors[0]['messages'] ?? [])));
        $this->assertSame('Lakeside', Person::query()->where('first_name', 'Ben')->sole()->city);
        $this->assertSame(1, Person::query()->where('first_name', 'Ben')->sole()->memberships()->count());
    }

    public function test_overlaps_from_before_are_reported_on_the_system_status_page_and_never_changed(): void
    {
        $this->admin();
        $ann = $this->person('Ann');
        $ben = $this->person('Ben');
        $cleo = $this->person('Cleo');
        // As older versions allowed: Member and Honorary member at the same time (Ann), touching on one day (Ben).
        $a1 = $ann->memberships()->create(['membership_type_id' => $this->member->id, 'starts_on' => '2020-01-01', 'joining_fee_cents' => 0]);
        $ann->memberships()->create(['membership_type_id' => $this->honorary->id, 'starts_on' => '2024-01-01', 'joining_fee_cents' => 0]);
        $ben->memberships()->create(['membership_type_id' => $this->member->id, 'starts_on' => '2020-01-01', 'ends_on' => '2024-01-01', 'joining_fee_cents' => 0]);
        $ben->memberships()->create(['membership_type_id' => $this->honorary->id, 'starts_on' => '2024-01-01', 'joining_fee_cents' => 0]);
        // One after the other: fine.
        $cleo->memberships()->create(['membership_type_id' => $this->member->id, 'starts_on' => '2020-01-01', 'ends_on' => '2023-12-31', 'joining_fee_cents' => 0]);
        $cleo->memberships()->create(['membership_type_id' => $this->honorary->id, 'starts_on' => '2024-01-01', 'joining_fee_cents' => 0]);
        $this->assertSame([$ann->id, $ben->id], MembershipOverlaps::personIds());

        // The upgrade notes what it found and changes nothing.
        $migration = require database_path('migrations/2028_01_02_000100_report_overlapping_memberships.php');
        $migration->up();
        $migration->up(); // a second run changes nothing
        $this->assertEquals(['people' => 2, 'at' => '2027-03-15'], json_decode((string) DB::table('system_meta')->where('key', 'membership_overlaps_at_upgrade')->value('value'), true));
        $this->assertSame(['2020-01-01', null], $this->days($a1));

        $this->get('/admin/system')->assertOk()->assertSee(__('memberships.overlaps.label'))->assertSeeHtml('2 people have memberships at the same time')
            ->assertSee('The update on '.$this->day('2027-03-15').' found 2.')->assertSee('Ann Example')->assertSee('Ben Example')->assertDontSee('Cleo Example')->assertSee('Honorary member '.$this->day('2024-01-01').' – open')->assertSeeHtml('/admin/people/'.$ann->getRouteKey());
        $this->assertTrue(SystemNotification::query()->where('key', MembershipOverlaps::NOTIFICATION)->whereNull('resolved_at')->exists());

        // Corrected by hand: the list and the notification go away.
        Memberships::change($a1, '2020-01-01', '2023-12-31');
        $ben->memberships()->where('membership_type_id', $this->member->id)->sole()->update(['ends_on' => '2023-12-31']);
        $this->assertSame([], MembershipOverlaps::checks());
        MembershipOverlaps::notify(app(SystemNotifications::class));
        $this->assertFalse(SystemNotification::query()->where('key', MembershipOverlaps::NOTIFICATION)->whereNull('resolved_at')->exists());
        $this->get('/admin/system')->assertOk()->assertDontSee(__('memberships.overlaps.label'));
    }
}
