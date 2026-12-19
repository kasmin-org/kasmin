<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Groups\Pages\CreateGroup;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Mail\Newsletter;
use App\Support\People\GroupMembers;
use App\Support\People\Guardianships;
use App\Support\People\RuleGroupRefresh;
use App\Support\People\RuleText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Livewire\Livewire;
use Tests\TestCase;

/** N11 (43): people from outside who only get the newsletter – list of people, rule of groups, REST and MCP. */
class NewsletterPeopleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('de');
        app(Defaults::class)->installRoles();
        $this->withoutMiddleware(AuthenticateSession::class);
        $form = PublicForm::query()->create(['slug' => 'newsletter', 'kind' => 'newsletter', 'title' => 'Newsletter', 'active' => true]);
        Newsletter::configure(true, $form->id, 'test');
    }

    private function person(string $name, bool $subscribed = true): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Beispiel', 'birth_date' => '1990-01-01']);
        Newsletter::set($person, $subscribed, 'test');

        return $person;
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    /** Everybody who is subscribed and has something else to do with the organisation; Nora only gets the newsletter. */
    private function people(): void
    {
        $this->person('Nora');
        $this->person('Otto', subscribed: false);
        $member = $this->person('Mia');
        $member->memberships()->create(['membership_type_id' => MembershipType::query()->create(['key' => 'full', 'name' => 'Mitglied', 'price_cents' => 0])->id, 'starts_on' => '2020-01-01', 'ends_on' => '2021-12-31']);
        $event = Event::query()->create(['title' => 'Lager', 'status' => 'open', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonths(2)]);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $this->person('Tina')->id, 'role_key' => 'child', 'status' => 'cancelled', 'registered_at' => now()]);
        $this->person('Rolf')->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        app(Guardianships::class)->add(Person::factory()->create(['first_name' => 'Kind', 'birth_date' => now()->subYears(9)]), $this->person('Eva'), 'test');
    }

    /** @return list<string> */
    private function names(string $state): array
    {
        return array_values(Newsletter::limit(Person::query(), $state)->orderBy('first_name')->get()->map(fn (Person $p): string => $p->first_name)->all());
    }

    public function test_only_the_newsletter_means_never_anything_else(): void
    {
        $this->people();
        $this->assertSame(['Eva', 'Mia', 'Nora', 'Rolf', 'Tina'], $this->names('subscribed'));
        $this->assertSame(['Kind', 'Otto'], $this->names('not'));
        $this->assertSame(['Nora'], $this->names('only'), 'a former member and a cancelled registration are more than the newsletter');
        $this->assertSame(6, Newsletter::without(Person::query())->count());
        Newsletter::set(Person::query()->where('first_name', 'Nora')->sole(), false, 'test');
        $this->assertSame([], $this->names('only'), 'the latest choice counts');
    }

    public function test_the_list_of_people_leaves_them_out_until_asked_for(): void
    {
        $this->people();
        $this->actingAs($this->admin());
        $nora = Person::query()->where('first_name', 'Nora')->sole();
        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $list = Livewire::test(ListPeople::class);
        $list->assertCanNotSeeTableRecords([$nora])->assertCanSeeTableRecords([$mia]);
        $list->assertSee('Eine Person bekommt nur den Newsletter und ist hier ausgeblendet.');
        $list->searchTable('Nora')->assertCanSeeTableRecords([$nora]);
        $list->assertSee('Nur Newsletter');
        $list->searchTable(null)->filterTable('newsletter', 'only')->assertCanSeeTableRecords([$nora])->assertCanNotSeeTableRecords([$mia]);
        $list->removeTableFilter('newsletter')->assertCanNotSeeTableRecords([$nora]);
        $list->toggle('newsletterOnly')->assertCanSeeTableRecords([$nora, $mia]);
        Livewire::test(ListPeople::class)->assertCanSeeTableRecords([$nora])->assertSee('Ausblenden'); // remembered for the session
        Newsletter::configure(false, null, 'test');
        $off = Livewire::test(ListPeople::class)->set('newsletterOnly', false);
        $off->assertCanSeeTableRecords([$nora])->assertDontSee('bekommt nur den Newsletter')->assertTableFilterHidden('newsletter');
    }

    public function test_a_rule_of_groups_reads_the_newsletter_and_follows_at_once(): void
    {
        $this->people();
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateGroup::class)->fillForm(['name' => 'Leserschaft', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'newsletter', 'value' => 'only']]]]);
        $page->assertSee('nur Newsletter')->assertSee('Zurzeit passt eine Person.');
        $page->call('create')->assertHasNoFormErrors();
        $group = Group::query()->where('name', 'Leserschaft')->sole();
        $this->assertSame(['Nora'], $group->people()->pluck('first_name')->all());
        $this->assertSame('NICHT für den Newsletter eingetragen', RuleText::sentence(['rules' => [['field' => 'newsletter', 'value' => 'subscribed', 'not' => true]]]));

        $refresh = app(RuleGroupRefresh::class);
        $refresh->flush();
        $nora = Person::query()->where('first_name', 'Nora')->sole();
        Newsletter::set($nora, false, 'test');
        $refresh->flush();
        $this->assertSame(0, $group->people()->count());
        Newsletter::set($nora, true, 'test');
        $refresh->flush();
        $this->assertSame(1, $group->people()->count());
        app(Guardianships::class)->add(Person::factory()->create(['birth_date' => now()->subYears(5)]), $nora, 'test'); // now a legal guardian
        $refresh->flush();
        $this->assertSame(0, $group->people()->count());
        $this->assertSame(5, app(GroupMembers::class)->matching(new Group(['kind' => 'dynamic', 'filter' => ['rules' => [['field' => 'newsletter', 'value' => 'subscribed']]]]))->count());
    }

    public function test_rest_filters_people_by_the_newsletter_and_takes_the_rule(): void
    {
        $this->people();
        $token = ApiToken::issue($this->admin(), 'test', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->getJson('/api/v1/people')->assertOk()->assertJsonPath('meta.total', 8);
        $this->withToken($token)->getJson('/api/v1/people?newsletter=only')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.first_name', 'Nora');
        $this->withToken($token)->getJson('/api/v1/people?newsletter=not')->assertOk()->assertJsonPath('meta.total', 3);
        $this->withToken($token)->getJson('/api/v1/people?newsletter=maybe')->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'Leserschaft', 'kind' => 'dynamic', 'filter' => ['rules' => [['field' => 'newsletter', 'value' => 'only']]]])->assertCreated()->assertJsonPath('data.members_count', 1);
        $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'X', 'kind' => 'dynamic', 'filter' => ['rules' => [['field' => 'newsletter', 'value' => 'yes']]]])->assertJsonValidationErrors(['filter.rules.0.value']);
    }
}
