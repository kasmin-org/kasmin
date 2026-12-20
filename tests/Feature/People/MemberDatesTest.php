<?php

namespace Tests\Feature\People;

use App\Filament\Pages\StatisticsPage;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\MembershipsRelationManager;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Group;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Lists\ListColumns;
use App\Support\Lists\ListPeople as PeopleOfList;
use App\Support\Mail\Placeholders;
use App\Support\Mail\TemplateCatalogue;
use App\Support\People\GroupMembers;
use App\Support\People\MemberDates;
use App\Support\People\Memberships;
use App\Support\People\PersonFields;
use App\Support\People\RuleText;
use App\Support\Privacy\DataExport;
use App\Support\Reports\Statistics;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Whether somebody is a member, since when and until when is worked out from the memberships – no field keeps it. A membership is
 * for good, or for the duration of an event (it hangs on a registration): the same type serves both. "Who was a member in 2015?" is
 * answered by the list of people and the statistics; the history is on the page of the person.
 */
class MemberDatesTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $regular;

    private MembershipType $associate;

    private Event $camp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->regular = MembershipType::query()->where('key', 'regular')->firstOrFail();
        $this->associate = MembershipType::query()->where('key', 'associate')->firstOrFail();
        $this->camp = Event::query()->create(['title' => 'Holiday camp 2015', 'starts_at' => '2015-08-01 10:00', 'ends_at' => '2015-08-08 16:00']);
    }

    private function login(string $role = 'administrator'): Person
    {
        $person = Person::factory()->create(['first_name' => 'Office', 'last_name' => ucfirst($role), 'birth_date' => '1980-01-01']);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    private function person(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1990-01-01']);
    }

    /** A membership for the duration of the camp of 2015, as a registration makes it. */
    private function atCamp(Person $person, ?MembershipType $type = null): Membership
    {
        $registration = Participation::query()->create(['event_id' => $this->camp->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => 'attended', 'registered_at' => '2015-05-01 10:00']);

        return $person->memberships()->create(['membership_type_id' => ($type ?? $this->associate)->id, 'participation_id' => $registration->id, 'starts_on' => '2015-08-01', 'ends_on' => '2015-08-08']);
    }

    /** @return array{status: string, day: string|null, joined: string|null, left: string|null} */
    private function dates(Person $person): array
    {
        return MemberDates::of($person->fresh(['memberships']) ?? $person);
    }

    public function test_status_joining_and_leaving_follow_the_memberships(): void
    {
        $ann = $this->person('Ann');
        $this->assertSame(['status' => 'never', 'day' => null, 'joined' => null, 'left' => null], $this->dates($ann));
        $this->assertSame('never a member', MemberDates::statusText($this->dates($ann)));

        // For the duration of an event only: a member then, but never joined.
        $this->atCamp($ann);
        $this->assertSame(['status' => 'ended', 'day' => '2015-08-08', 'joined' => null, 'left' => null], $this->dates($ann));
        $this->assertSame('ended on '.Carbon::parse('2015-08-08')->isoFormat('L'), MemberDates::statusText($this->dates($ann)));

        // Joined, left, joined again: the first day of the first lasting membership, and no day of leaving while one is open.
        $first = Memberships::add($ann, $this->associate, '2018-09-01', '2023-02-28');
        $this->assertSame(['status' => 'ended', 'day' => '2023-02-28', 'joined' => '2018-09-01', 'left' => '2023-02-28'], $this->dates($ann));
        Memberships::add($ann, $this->regular, '2023-03-01');
        $this->assertSame(['status' => 'running', 'day' => null, 'joined' => '2018-09-01', 'left' => null], $this->dates($ann));
        $this->assertSame(8, MemberDates::years($ann->refresh()));

        // Corrected or deleted: the days follow at once, nothing is kept anywhere.
        Memberships::change($first->refresh(), '2017-01-01', '2023-02-28');
        $this->assertSame('2017-01-01', $this->dates($ann)['joined']);
        $first->delete();
        $this->assertSame('2023-03-01', $this->dates($ann)['joined']);
        $this->assertSame(0, DB::table('person_field_values')->where('person_id', $ann->id)->whereNotNull('date_value')->count());

        // A membership that begins later; one that never came into effect (ended on the day before its first day) counts nowhere.
        $ben = $this->person('Ben');
        Memberships::add($ben, $this->regular, '2027-07-01');
        $this->assertSame(['status' => 'future', 'day' => '2027-07-01', 'joined' => '2027-07-01', 'left' => null], $this->dates($ben));
        $this->assertNull(MemberDates::years($ben->refresh()), 'no member yet');
        $cem = $this->person('Cem');
        $cem->memberships()->create(['membership_type_id' => $this->regular->id, 'starts_on' => '2026-03-01', 'ends_on' => '2026-02-28']);
        $this->assertSame(MemberDates::NEVER, $this->dates($cem));

        // For many people at once: one query, the same answers.
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $all = MemberDates::forPeople([$ann->id, $ben->id, $cem->id, 0]);
        $this->assertSame(1, $queries);
        $this->assertSame([$this->dates($ann), $this->dates($ben), MemberDates::NEVER], [$all[$ann->id], $all[$ben->id], $all[$cem->id]]);
    }

    public function test_the_list_of_people_answers_who_was_a_member_in_a_year(): void
    {
        $this->login('board');
        $lasting = $this->person('Lasting');
        Memberships::add($lasting, $this->regular, '2010-05-01');
        $left = $this->person('Left');
        Memberships::add($left, $this->regular, '2012-01-01', '2015-06-30');
        $camper = $this->person('Camper');
        $this->atCamp($camper);
        $later = $this->person('Later');
        Memberships::add($later, $this->regular, '2016-01-01');
        $none = $this->person('None');

        // The days of joining and leaving as columns.
        Livewire::test(ListPeople::class)->assertTableColumnStateSet('member_joined', '2012-01-01', $left)->assertTableColumnStateSet('member_left', '2015-06-30', $left)
            ->assertTableColumnStateSet('member_joined', '2010-05-01', $lasting)->assertTableColumnStateSet('member_left', null, $lasting)
            ->assertTableColumnStateSet('member_joined', null, $camper)->assertTableColumnStateSet('member_left', null, $camper);

        // A period: everybody who was a member on at least one of its days, also for the duration of an event – and told apart.
        $in2015 = ['state' => 'running', 'on' => '2015-01-01', 'until' => '2015-12-31'];
        Livewire::test(ListPeople::class)->filterTable('membership_state', $in2015)->assertCanSeeTableRecords([$lasting, $left, $camper])->assertCanNotSeeTableRecords([$later, $none])
            ->assertTableColumnStateSet('membership_type', 'Associate member – Holiday camp 2015 (ended)', $camper)
            ->assertTableColumnStateSet('membership_type', 'Regular member (ended)', $left)->assertTableColumnStateSet('membership_type', 'Regular member', $lasting);
        Livewire::test(ListPeople::class)->filterTable('membership_state', $in2015 + ['kind' => 'event'])->assertCanSeeTableRecords([$camper])->assertCanNotSeeTableRecords([$lasting, $left, $later]);
        Livewire::test(ListPeople::class)->filterTable('membership_state', $in2015 + ['kind' => 'lasting'])->assertCanSeeTableRecords([$lasting, $left])->assertCanNotSeeTableRecords([$camper, $later]);
        Livewire::test(ListPeople::class)->filterTable('membership_state', $in2015 + ['type' => $this->associate->id])->assertCanSeeTableRecords([$camper])->assertCanNotSeeTableRecords([$lasting, $left]);
        // One day, as before: the reference day.
        Livewire::test(ListPeople::class)->filterTable('membership_state', ['state' => 'running', 'on' => '2015-08-05'])->assertCanSeeTableRecords([$lasting, $camper])->assertCanNotSeeTableRecords([$left, $later]);
        // No member in the whole period.
        Livewire::test(ListPeople::class)->filterTable('membership_state', ['state' => 'none'] + $in2015)->assertCanSeeTableRecords([$later, $none])->assertCanNotSeeTableRecords([$lasting, $left, $camper]);
        // The quick choice only fills in the two days.
        Livewire::test(ListPeople::class)->set('tableFilters.membership_state.year', '2015')
            ->assertSet('tableFilters.membership_state.on', '2015-01-01')->assertSet('tableFilters.membership_state.until', '2015-12-31');

        // Jubilees: a member today, joined at least so many years ago.
        Livewire::test(ListPeople::class)->resetTableFilters()->filterTable('member_years', ['years' => 15])->assertCanSeeTableRecords([$lasting])->assertCanNotSeeTableRecords([$left, $camper, $later, $none]);
        Livewire::test(ListPeople::class)->resetTableFilters()->filterTable('member_years', ['years' => 11])->assertCanSeeTableRecords([$lasting, $later])->assertCanNotSeeTableRecords([$left, $camper, $none]);
    }

    public function test_the_statistics_count_the_members_of_a_period_and_tell_event_members_apart(): void
    {
        $lasting = $this->person('Lasting');
        Memberships::add($lasting, $this->regular, '2010-05-01');
        Memberships::add($this->person('Left'), $this->associate, '2012-01-01', '2015-06-30');
        $this->atCamp($this->person('Camper'));
        $this->atCamp($lasting, $this->regular)->forceDelete(); // a member for good needs none for the camp
        Memberships::add($this->person('Later'), $this->regular, '2016-01-01');

        $in2015 = app(Statistics::class)->members(Carbon::parse('2015-01-01'), true, Carbon::parse('2015-12-31'));
        $this->assertSame(['on' => '2015-01-01', 'until' => '2015-12-31', 'total' => 2, 'event_only' => 1], array_diff_key($in2015, ['types' => 0]));
        $this->assertSame([['type' => 'Associate member', 'for_event' => false, 'count' => 1], ['type' => 'Regular member', 'for_event' => false, 'count' => 1], ['type' => 'Associate member', 'for_event' => true, 'count' => 1]], $in2015['types']);
        $this->assertSame([2, 0], [app(Statistics::class)->members(Carbon::parse('2027-03-15'))['total'], app(Statistics::class)->members(Carbon::parse('2027-03-15'), true)['event_only']]);

        $this->login('board');
        Livewire::test(StatisticsPage::class)->call('membersInYear', 2015)->assertSet('membersOn', '2015-01-01')->assertSet('membersUntil', '2015-12-31')
            ->assertSeeInOrder(['Regular member', 'Associate member', '(for the duration of an event)', __('reports.members_event_only')]);
    }

    public function test_groups_by_rules_take_members_for_good_and_know_the_years_of_membership(): void
    {
        $old = $this->person('Old');
        Memberships::add($old, $this->regular, '2001-06-01');
        $new = $this->person('New');
        Memberships::add($new, $this->regular, '2026-09-01');
        $left = $this->person('Left');
        Memberships::add($left, $this->regular, '1990-01-01', '2020-12-31');
        // A member for the duration of an event that runs today, with the same type.
        $guest = $this->person('Guest');
        $today = Event::query()->create(['title' => 'Spring weekend', 'starts_at' => '2027-03-14 10:00', 'ends_at' => '2027-03-16 16:00']);
        $registration = Participation::query()->create(['event_id' => $today->id, 'person_id' => $guest->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $guest->memberships()->create(['membership_type_id' => $this->regular->id, 'participation_id' => $registration->id, 'starts_on' => '2027-03-14', 'ends_on' => '2027-03-16']);

        $group = fn (string $name, array $rule): Group => Group::query()->create(['name' => $name, 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [$rule]]]);
        $members = $group('Members', ['field' => 'membership', 'value' => $this->regular->id]);
        $jubilee = $group('25 years', ['field' => 'member_years', 'min' => 25]);
        $firstYear = $group('First year', ['field' => 'member_years', 'max' => 0]);
        app(GroupMembers::class)->updateAll();
        $in = fn (Group $g): array => $g->people()->orderBy('people.id')->pluck('people.id')->all();
        $this->assertSame([$old->id, $new->id], $in($members), 'who left and who is a member for an event only are no members of the club');
        $this->assertSame([[$old->id], [$new->id]], [$in($jubilee), $in($firstYear)]);
        $this->assertSame('a member for from 25 years', RuleText::sentence((array) $jubilee->filter));

        // REST takes the rule as the form does.
        $token = ApiToken::issue($this->login(), 'rules', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/groups/'.$jubilee->id, ['filter' => ['match' => 'all', 'rules' => [['field' => 'member_years', 'min' => 20, 'max' => 30]]]])->assertOk();
        $this->withToken($token)->patchJson('/api/v1/groups/'.$jubilee->id, ['filter' => ['match' => 'all', 'rules' => [['field' => 'member_years']]]])->assertUnprocessable();
    }

    public function test_the_page_of_a_person_shows_the_status_and_the_history_and_changes_only_what_lasts(): void
    {
        $this->login();
        $ann = $this->person('Ann');
        $atCamp = $this->atCamp($ann);
        $old = Memberships::add($ann, $this->associate, '2018-09-01', '2023-02-28');
        $running = Memberships::add($ann, $this->regular, '2023-03-01');

        $this->get('/admin/people/'.$ann->id)->assertOk()->assertSeeInOrder(['Member', 'Regular member – running', 'Date of joining', Carbon::parse('2018-09-01')->isoFormat('ll')])
            ->assertDontSee('Date of leaving');
        $page = ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class];
        $list = Livewire::test(MembershipsRelationManager::class, $page)->assertCanSeeTableRecords([$running, $old, $atCamp], inOrder: true)
            ->assertTableColumnStateSet('membership_type_id', 'Regular member', $running)->assertTableColumnStateSet('starts_on', 'since '.Carbon::parse('2023-03-01')->isoFormat('L'), $running)
            ->assertTableColumnStateSet('membership_type_id', 'Holiday camp 2015 (Associate member)', $atCamp)
            ->assertTableColumnStateSet('starts_on', Carbon::parse('2015-08-01')->isoFormat('L').' to '.Carbon::parse('2015-08-08')->isoFormat('L'), $atCamp);
        // For the duration of an event: it follows the registration and is changed there.
        $list->assertTableActionHidden('edit', $atCamp)->assertTableActionHidden('delete', $atCamp)->assertTableActionHidden('end', $atCamp)->assertTableActionVisible('event', $atCamp)
            ->assertTableActionVisible('edit', $old)->assertTableActionVisible('delete', $old)->assertTableActionVisible('end', $running)->assertTableActionHidden('event', $running);

        // Type, first and last day of a lasting membership can be corrected.
        $list->callTableAction('edit', $old, data: ['membership_type_id' => $this->regular->id, 'starts_on' => '2018-10-01', 'ends_on' => '2023-02-28'])->assertHasNoTableActionErrors();
        $this->assertSame([$this->regular->id, '2018-10-01'], [$old->refresh()->membership_type_id, $old->getAttribute('starts_on')?->toDateString()]);
        $this->assertSame('2018-10-01', $this->dates($ann)['joined']);

        // Who has left: the day of leaving is shown.
        Memberships::end($running, '2027-01-31');
        $this->get('/admin/people/'.$ann->id)->assertOk()->assertSee('ended on '.Carbon::parse('2027-01-31')->isoFormat('L'))->assertSeeInOrder(['Date of leaving', Carbon::parse('2027-01-31')->isoFormat('ll')]);
    }

    public function test_a_new_person_needs_only_the_type_and_the_day_of_joining(): void
    {
        $this->login();
        $number = PersonField::query()->where('type', 'auto_number')->sole();
        Livewire::test(CreatePerson::class)->fillForm(['first_name' => 'Nora', 'last_name' => 'New', 'membership_type_id' => $this->regular->id])
            ->assertSchemaStateSet(['membership_starts_on' => '2027-03-15'])->fillForm(['membership_starts_on' => '2027-02-01'])->call('create')->assertHasNoFormErrors();
        $nora = Person::query()->where('first_name', 'Nora')->sole();
        $membership = $nora->memberships()->sole();
        $this->assertSame([$this->regular->id, '2027-02-01', null, null], [$membership->membership_type_id, $membership->getAttribute('starts_on')?->toDateString(), $membership->getAttribute('ends_on'), $membership->participation_id]);
        $this->assertSame('M-0001', app(PersonFields::class)->values($nora)[$number->id] ?? null, 'the member number comes with the membership');

        // Without a type: a person who is no member.
        Livewire::test(CreatePerson::class)->fillForm(['first_name' => 'Gus', 'last_name' => 'Guest'])->call('create')->assertHasNoFormErrors();
        $this->assertSame(0, Person::query()->where('first_name', 'Gus')->sole()->memberships()->count());
    }

    public function test_an_import_turns_the_days_of_joining_and_leaving_into_a_membership(): void
    {
        $importer = app(PeopleImporter::class);
        $rows = [
            ['first_name' => 'Ida', 'last_name' => 'Import', 'email' => 'ida@example.org', 'membership_start' => '12.05.2001'],
            ['first_name' => 'Jon', 'last_name' => 'Import', 'email' => 'jon@example.org', 'membership_start' => '2010-01-01', 'membership_end' => '2019-12-31', 'membership_type' => 'Honorary member'],
            ['first_name' => 'Kim', 'last_name' => 'Import', 'email' => 'kim@example.org'],
        ];
        $this->assertSame([[], [], []], array_column($importer->plan($rows, 'old')['rows'], 'messages'));
        $importer->import($rows, 'old');
        $of = fn (string $first): Person => Person::query()->where('first_name', $first)->with('memberships.type')->sole();
        // Without a type: the first one of the list.
        $this->assertSame(['Regular member', '2001-05-12', null], [$of('Ida')->memberships->sole()->type?->name, MemberDates::of($of('Ida'))['joined'], MemberDates::of($of('Ida'))['left']]);
        $this->assertSame(['Honorary member', '2010-01-01', '2019-12-31'], [$of('Jon')->memberships->sole()->type?->name, MemberDates::of($of('Jon'))['joined'], MemberDates::of($of('Jon'))['left']]);
        $this->assertSame(0, $of('Kim')->memberships->count());

        // No membership type at all: the row says so instead of dropping the day.
        Membership::query()->delete();
        MembershipType::query()->delete();
        $plan = $importer->plan([['first_name' => 'Lea', 'last_name' => 'Import', 'email' => 'lea@example.org', 'membership_start' => '2020-01-01']], 'old');
        $this->assertSame(['membership_start needs a membership type: create one first'], $plan['rows'][0]['messages']);
    }

    public function test_mails_lists_and_the_copy_of_the_data_know_the_days(): void
    {
        $ann = $this->person('Ann');
        Memberships::add($ann, $this->regular, '2018-09-01', '2023-02-28');
        $atCamp = $this->atCamp($ann);
        $ben = $this->person('Ben');

        $values = app(Placeholders::class)->for($ann->refresh(), 'en');
        $this->assertSame(['1 September 2018', '28 February 2023'], [data_get($values, 'recipient.member_since'), data_get($values, 'recipient.member_until')]);
        $this->assertSame(['', ''], [data_get(app(Placeholders::class)->for($ben, 'en'), 'recipient.member_since'), data_get(app(Placeholders::class)->for($ben, 'de'), 'recipient.member_until')]);
        $this->assertSame('01.09.2018', data_get(app(Placeholders::class)->for($ann, 'de'), 'recipient.member_since'));
        $fields = array_merge(...array_values(TemplateCatalogue::fields()));
        $this->assertSame(['Date of joining (member since)', 'Date of leaving'], [$fields['recipient.member_since'] ?? null, $fields['recipient.member_until'] ?? null]);

        // A column of the lists of an event and of own lists, read once for everybody on the list.
        $this->login();
        $people = new PeopleOfList($this->camp, Participation::query()->with('person')->get(), [$ben]);
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->assertSame([Carbon::parse('2018-09-01')->isoFormat('L'), Carbon::parse('2023-02-28')->isoFormat('L'), '', ''],
            [ListColumns::text('member_joined', $people, $ann, null), ListColumns::text('member_left', $people, $ann, null), ListColumns::text('member_joined', $people, $ben, null), ListColumns::text('member_left', $people, $ben, null)]);
        $this->assertSame(1, $queries);
        $this->assertSame(['Date of joining', 'Date of leaving'], [ListColumns::label('member_joined'), ListColumns::label('member_left')]);
        $this->assertTrue(ListColumns::shown('member_joined', $this->camp));

        $copy = app(DataExport::class)->for($ann)['person']['memberships'];
        $this->assertEqualsCanonicalizing([['type' => 'Regular member', 'from' => '2018-09-01 00:00:00', 'to' => '2023-02-28 00:00:00'], ['type' => 'Associate member', 'from' => '2015-08-01 00:00:00', 'to' => '2015-08-08 00:00:00', 'event' => 'Holiday camp 2015']], $copy);
        $this->assertTrue($atCamp->isForEvent());
    }

    /** A date field is a field like any other: nothing fills it in, and only an automatic number is given out. */
    public function test_no_date_field_follows_the_memberships_any_more(): void
    {
        $admin = $this->login();
        $since = PersonField::query()->create(['name' => 'Baptised on', 'type' => 'date', 'auto_assign' => 'year_membership'])->refresh();
        $this->assertNull(PersonField::autoAssignOf('date', 'year_membership'));
        $this->assertFalse($since->fillsItself());
        $ann = $this->person('Ann');
        Memberships::add($ann, $this->regular, '2027-03-01');
        $this->assertArrayNotHasKey($since->id, app(PersonFields::class)->values($ann));
        $this->assertSame(['assigned' => 0, 'remaining' => 0], app(PersonFields::class)->assignInTime($since));

        Livewire::test(ManagePersonFields::class)->assertTableActionHidden('assign_missing', $since)
            ->mountAction('create')->set('mountedActions.0.data.type', 'date')->assertFormFieldHidden('auto_assign')
            ->set('mountedActions.0.data.type', 'auto_number')->assertFormFieldVisible('auto_assign')->assertSet('mountedActions.0.data.auto_assign', 'year_membership');

        $token = ApiToken::issue($admin, 'fields', ['people:read', 'people:write', 'settings:write'])['plain'];
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'First aid until', 'type' => 'date'])->assertCreated()->assertJsonPath('data.auto_assign', null);
        $this->withToken($token)->postJson('/api/v1/person-fields/'.$since->id.'/numbers')->assertUnprocessable()->assertJsonValidationErrors('field');
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'Badge', 'type' => 'auto_number'])->assertCreated()->assertJsonPath('data.auto_assign', 'year_membership');
    }
}
