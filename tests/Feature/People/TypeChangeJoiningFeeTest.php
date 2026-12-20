<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\MembershipsRelationManager;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\Memberships;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Decision 3B: a change of the membership type owes no joining fee – on every way in (business logic, person page, REST, MCP,
 * import); only a real new entry, without a yearly membership on the day before, owes it.
 */
class TypeChangeJoiningFeeTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $member;

    private MembershipType $supporting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        MembershipType::query()->whereIn('key', ['supporting', 'honorary'])->delete(); // N10: of the standard content; these tests make their own
        Mail::fake();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->member = MembershipType::query()->create(['name' => 'Member', 'pays_fee' => true, 'fee_cents' => 4000, 'joining_fee_cents' => 3000]);
        $this->supporting = MembershipType::query()->create(['name' => 'Supporting member', 'pays_fee' => true, 'fee_cents' => 2000, 'joining_fee_cents' => 5000, 'joining_fee_installments' => 2]);
    }

    private function person(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1990-01-01']);
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Office', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($person->id, 'office@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    /** @return array{0: int, 1: int} */
    private function fee(Membership $membership): array
    {
        $membership->refresh();

        return [$membership->joining_fee_cents, $membership->joining_fee_installments];
    }

    public function test_a_change_of_the_type_owes_no_joining_fee_a_new_entry_does(): void
    {
        $ann = $this->person('Ann');
        $first = Memberships::add($ann, $this->member, '2020-01-01');
        $this->assertSame([3000, 1], $this->fee($first), 'joining for the first time');
        $this->assertFalse($first->joiningFeeWaived);

        // The running membership ends the day before: a change of the type, also with a fee given explicitly.
        $changed = Memberships::add($ann, $this->supporting, '2027-04-01', null, 5000, 2);
        $this->assertSame([0, 1], $this->fee($changed));
        $this->assertTrue($changed->joiningFeeWaived);

        // A membership that already ended on the day before counts the same (e.g. ended with "End membership on …").
        $ben = $this->person('Ben');
        Memberships::end(Memberships::add($ben, $this->member, '2020-01-01'), '2026-12-31');
        $this->assertSame([0, 1], $this->fee(Memberships::add($ben, $this->supporting, '2027-01-01')));

        // A gap of one day is a new entry: the joining fee of the type.
        $cleo = $this->person('Cleo');
        Memberships::end(Memberships::add($cleo, $this->member, '2020-01-01'), '2026-12-30');
        $this->assertSame([5000, 2], $this->fee(Memberships::add($cleo, $this->supporting, '2027-01-01')));
    }

    public function test_a_membership_for_the_duration_of_an_event_is_no_membership_to_change_from(): void
    {
        // Of whatever type: here even of the type that is joined afterwards.
        $dana = $this->person('Dana');
        $camp = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-03-10 10:00', 'ends_at' => '2027-03-20 16:00']);
        $registration = Participation::query()->create(['event_id' => $camp->id, 'person_id' => $dana->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $dana->memberships()->create(['membership_type_id' => $this->member->id, 'participation_id' => $registration->id, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-20']);

        $this->assertSame([3000, 1], $this->fee(Memberships::add($dana, $this->member, '2027-03-16')), 'whoever joins after a camp joins');
    }

    public function test_person_page_rest_mcp_and_import(): void
    {
        $admin = $this->admin();
        $ann = $this->person('Ann');
        Memberships::add($ann, $this->member, '2020-01-01');
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class])
            // The form proposes the joining fee of the type; a change of the type leaves it out all the same.
            ->callTableAction('create', data: ['membership_type_id' => $this->supporting->id, 'starts_on' => '2027-04-01', 'joining_fee_cents' => '50.00', 'joining_fee_installments' => 2])
            ->assertHasNoTableActionErrors()->assertNotified(__('memberships.joining_fee_waived'));
        $this->assertSame([0, 1], $this->fee($ann->memberships()->where('membership_type_id', $this->supporting->id)->sole()));

        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($admin, 'test', ['people:read', 'people:write'], true)['plain'];
        $ben = $this->person('Ben');
        $url = '/api/v1/people/'.$ben->public_id.'/memberships';
        $this->withToken($token)->postJson($url, ['type' => 'Member', 'starts_on' => '2020-01-01'])->assertCreated()->assertJsonPath('data.0.joining_fee', 30);
        $this->withToken($token)->postJson($url, ['type' => 'Supporting member', 'starts_on' => '2027-04-01', 'joining_fee' => 50])->assertCreated()
            ->assertJsonPath('data.0.name', 'Supporting member')->assertJsonPath('data.0.joining_fee', 0);

        $cleo = $this->person('Cleo');
        Memberships::add($cleo, $this->member, '2020-01-01');
        $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'add_membership',
                'arguments' => ['person' => $cleo->public_id, 'type' => 'Supporting member', 'starts_on' => '2027-04-01']]])->assertOk();
        $this->assertSame([0, 1], $this->fee($cleo->memberships()->where('membership_type_id', $this->supporting->id)->sole()));

        // The import never charges a joining fee (V18), a change of the type neither.
        $row = ['first_name' => 'Dana', 'last_name' => 'Example', 'birth_date' => '1990-01-01'];
        app(PeopleImporter::class)->import([$row + ['membership_type' => 'Member', 'membership_start' => '2020-01-01']], 'test');
        app(PeopleImporter::class)->import([$row + ['membership_type' => 'Supporting member', 'membership_start' => '2027-04-01']], 'test');
        $dana = Person::query()->where('first_name', 'Dana')->sole();
        $this->assertSame([[0, 1], [0, 1]], $dana->memberships()->oldest('starts_on')->get()->map(fn (Membership $m) => $this->fee($m))->all());
    }
}
