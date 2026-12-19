<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Mail\ConfirmSubmissionMail;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Form;
use App\Models\Group;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use App\Support\People\Memberships;
use App\Support\People\PersonFields;
use App\Support\People\PortalFields;
use App\Support\System\TimeBudget;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * N11 (36): a date such as the day of joining takes the first day of the first membership – while it is empty, however the
 * membership is made, and never over a date that is there.
 */
class JoiningDateTest extends TestCase
{
    use RefreshDatabase;

    private PersonField $since;

    private MembershipType $member;

    private MembershipType $honorary;

    private MembershipType $guest;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        PersonField::query()->delete();
        app()->setLocale('en');
        $this->since = $this->field('Member since', 'year_membership');
        $this->member = MembershipType::query()->where('key', 'regular')->firstOrFail();
        $this->honorary = MembershipType::query()->where('key', 'honorary')->firstOrFail();
        $this->guest = MembershipType::query()->create(['name' => 'Camp guest', 'validity' => 'event']);
    }

    protected function tearDown(): void
    {
        TimeBudget::$seconds = null;
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $more */
    private function field(string $name, ?string $auto, array $more = []): PersonField
    {
        return PersonField::query()->create(['name' => $name, 'type' => 'date', 'auto_assign' => $auto] + $more)->refresh();
    }

    private function date(Person $person, ?PersonField $field = null): mixed
    {
        return app(PersonFields::class)->values($person)[($field ?? $this->since)->id] ?? null;
    }

    private function administrator(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'alex@example.org');
    }

    private function confirmToken(): string
    {
        $token = '';
        Mail::assertSent(ConfirmSubmissionMail::class, function (ConfirmSubmissionMail $mail) use (&$token): bool {
            $token = basename($mail->url);

            return true;
        });

        return $token;
    }

    public function test_the_first_membership_fills_in_its_first_day_and_nothing_changes_it_later(): void
    {
        $ann = Person::factory()->create();
        $this->assertNull($this->date($ann));
        $first = Memberships::add($ann, $this->member, '2027-03-01');
        $this->assertSame('2027-03-01', $this->date($ann));
        $this->assertEquals(['fields' => [$this->since->key]], AuditEvent::query()->where('action', 'person.fields_changed')->sole()->meta, 'the log names the field, not the date');

        Memberships::add($ann, $this->honorary, '2031-01-01');
        Memberships::change($first->refresh(), '2027-02-01', '2030-12-31');
        $this->assertSame('2027-03-01', $this->date($ann), 'another type, a corrected first day');

        // Emptied by hand: the next membership finds it empty, and the first day of the first one counts.
        app(PersonFields::class)->setMany($ann, [$this->since->id => null]);
        Memberships::add($ann, $this->member, '2035-01-01');
        $this->assertSame('2027-02-01', $this->date($ann));

        $ben = Person::factory()->create();
        app(PersonFields::class)->setMany($ben, [$this->since->id => '2001-05-12']);
        Memberships::add($ben, $this->member, '2027-01-01');
        $this->assertSame('2001-05-12', $this->date($ben), 'a date that is there stays');
    }

    public function test_which_memberships_count_for_which_date(): void
    {
        $any = $this->field('First here', 'any_membership');
        $byHand = $this->field('Passport until', null);
        $off = $this->field('Old', 'year_membership', ['active' => false]);

        $ann = Person::factory()->create();
        $ann->memberships()->create(['membership_type_id' => $this->guest->id, 'starts_on' => '2027-07-01', 'ends_on' => '2027-07-10']);
        $this->assertSame([null, '2027-07-01'], [$this->date($ann), $this->date($ann, $any)], 'a membership for an event counts only for "any"');
        Memberships::add($ann, $this->member, '2028-01-01');
        $this->assertSame(['2028-01-01', '2027-07-01'], [$this->date($ann), $this->date($ann, $any)]);
        $this->assertSame([null, 0], [$this->date($ann, $byHand), PersonFieldValue::query()->where('person_field_id', $off->id)->count()]);

        // Never paid, ended on the day before its first day: it never came into effect.
        $ben = Person::factory()->create();
        $ben->memberships()->create(['membership_type_id' => $this->member->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-02-28']);
        $this->assertNull($this->date($ben));
        $this->assertSame(['assigned' => 0, 'remaining' => 0], app(PersonFields::class)->assignInTime($this->since));

        $nobody = Person::factory()->create(['anonymised_at' => now()]);
        $nobody->memberships()->create(['membership_type_id' => $this->member->id, 'starts_on' => '2027-03-01']);
        $this->assertSame(0, PersonFieldValue::query()->where('person_id', $nobody->id)->count());

        // As for a number, the setting alone decides: "For whom" only says who sees the date.
        $team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        PersonFields::setAppliesTo($this->since, 'groups', [$team->id]);
        $cem = Person::factory()->create();
        Memberships::add($cem, $this->member, '2027-05-01');
        $this->assertNull($this->date($cem));
        GroupMembers::join($team, $cem->id, 'manual');
        $this->assertSame('2027-05-01', $this->date($cem));
    }

    public function test_members_who_are_there_already_get_it_with_one_click_or_by_rest(): void
    {
        $this->since->delete();
        $people = Person::factory()->count(3)->create();
        foreach ($people as $index => $person) {
            Memberships::add($person, $this->member, '202'.$index.'-04-01', '202'.$index.'-12-31');
            Memberships::add($person, $this->member, '2027-01-01');
        }
        Person::factory()->create(); // no member
        $field = $this->field('Joined', 'year_membership');
        app(PersonFields::class)->setMany($people[2], [$field->id => '1999-01-01']);
        $byHand = $this->field('Passport until', 'manual');

        $this->actingAs($admin = $this->administrator());
        Livewire::test(ManagePersonFields::class)->assertTableActionHidden('assign_missing', $byHand)
            ->assertTableActionHasLabel('assign_missing', 'Fill in for everybody without a date', $field)
            ->callTableAction('assign_missing', $field)->assertNotified('Filled in for 2 people.');
        $this->assertSame(['2020-04-01', '2021-04-01', '1999-01-01'], $people->map(fn (Person $person): mixed => $this->date($person, $field))->all());
        Livewire::test(ManagePersonFields::class)->callTableAction('assign_missing', $field)->assertNotified('There was nothing to fill in.');

        PersonFieldValue::query()->where('person_field_id', $field->id)->delete();
        $token = ApiToken::issue($admin, 'dates', ['people:write', 'people:read'])['plain'];
        $this->withToken($token)->postJson('/api/v1/person-fields/Joined/numbers', ['people' => [$people[1]->public_id]])->assertOk()
            ->assertExactJson(['data' => ['assigned' => 1, 'remaining' => 0, 'next_number' => null]]);
        $this->assertSame([null, '2021-04-01'], [$this->date($people[0], $field), $this->date($people[1], $field)], 'only the people named');
        $this->withToken($token)->postJson('/api/v1/person-fields/'.$byHand->id.'/numbers')->assertUnprocessable()->assertJsonValidationErrors('field');
    }

    public function test_many_members_are_filled_in_blocks_and_the_cron_job_does_the_rest(): void
    {
        $this->since->delete();
        foreach (Person::factory()->count(PersonFields::NUMBER_BLOCK + 5)->create() as $person) {
            Membership::withoutEvents(fn () => $person->memberships()->create(['membership_type_id' => $this->member->id, 'starts_on' => '2026-01-01']));
        }
        $field = $this->field('Joined', 'year_membership');
        TimeBudget::$seconds = 0.0; // one block per call
        $this->assertSame(['assigned' => PersonFields::NUMBER_BLOCK, 'remaining' => 5], app(PersonFields::class)->assignInTime($field));
        $this->assertSame(5, app(PersonFields::class)->pendingCount($field->refresh()));
        Artisan::call('kasmin:continue');
        $this->assertNull($field->refresh()->numbers_pending);
        $this->assertSame(PersonFields::NUMBER_BLOCK + 5, PersonFieldValue::query()->where('person_field_id', $field->id)->whereDate('date_value', '2026-01-01')->count());
    }

    public function test_a_new_date_fills_in_nothing_unless_it_is_told_to(): void
    {
        $this->actingAs($admin = $this->administrator());
        $page = Livewire::test(ManagePersonFields::class)->mountAction('create')
            ->set('mountedActions.0.data.type', 'auto_number')->assertSet('mountedActions.0.data.auto_assign', 'year_membership')
            ->assertFormFieldExists('auto_assign', 'mountedActionSchema0', fn (Select $field): bool => $field->getLabel() === 'Given out' && array_key_exists('new', $field->getOptions()))
            ->set('mountedActions.0.data.type', 'date')->assertSet('mountedActions.0.data.auto_assign', 'manual')
            ->assertFormFieldExists('auto_assign', 'mountedActionSchema0', fn (Select $field): bool => $field->getLabel() === 'Filled in automatically' && array_keys($field->getOptions()) === ['manual', 'year_membership', 'any_membership']);
        $page->fillForm(['name' => 'Passport until'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('manual', PersonField::query()->where('name', 'Passport until')->value('auto_assign'));
        Livewire::test(ManagePersonFields::class)->callTableAction('edit', PersonField::query()->where('name', 'Passport until')->firstOrFail(), ['auto_assign' => 'any_membership'])->assertHasNoTableActionErrors();
        $this->assertSame('any_membership', PersonField::query()->where('name', 'Passport until')->value('auto_assign'));

        $token = ApiToken::issue($admin, 'fields', ['people:read', 'settings:write'])['plain'];
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'First aid until', 'type' => 'date'])->assertCreated()->assertJsonPath('data.auto_assign', 'manual');
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'Seen', 'type' => 'date', 'auto_assign' => 'new'])->assertUnprocessable()->assertJsonValidationErrors('auto_assign');
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'Badge', 'type' => 'auto_number'])->assertCreated()->assertJsonPath('data.auto_assign', 'year_membership');
        $this->withToken($token)->patchJson('/api/v1/person-fields/Badge', ['type' => 'date'])->assertOk()->assertJsonPath('data.auto_assign', 'manual');
        $this->withToken($token)->patchJson('/api/v1/person-fields/Badge', ['auto_assign' => 'year_membership'])->assertOk()->assertJsonPath('data.auto_assign', 'year_membership');
        $this->withToken($token)->patchJson('/api/v1/person-fields/Badge', ['help' => 'Since when'])->assertOk()->assertJsonPath('data.auto_assign', 'year_membership');
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'Car', 'type' => 'text'])->assertCreated()->assertJsonPath('data.auto_assign', null);
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function row(string $first, array $more = []): array
    {
        return $more + ['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => '1990-01-01', 'membership_type' => $this->member->name, 'membership_start' => '2027-01-01'];
    }

    public function test_a_date_in_the_file_counts_and_a_rollback_empties_what_the_membership_filled_in(): void
    {
        $importer = app(PeopleImporter::class);
        $ann = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $batch = $importer->import([$this->row('Ann'), $this->row('Ben', ['field:Member since' => '12.05.2001']), $this->row('Cem')], 'list');
        $of = fn (string $first): Person => Person::query()->where('first_name', $first)->sole();
        $this->assertSame(['2027-01-01', '2001-05-12', '2027-01-01'], [$this->date($ann), $this->date($of('Ben')), $this->date($of('Cem'))]);

        $this->travel(1)->minutes();
        $importer->rollback($batch->refresh());
        $this->assertSame([null, 0], [$this->date($ann), $ann->memberships()->count()]);
        $this->assertSame(0, PersonFieldValue::query()->count());
        $importer->import([$this->row('Ann', ['membership_start' => '2019-01-01'])], 'list');
        $this->assertSame('2019-01-01', $this->date($ann), 'the next import finds it empty');

        // Also for a field only for some groups, whose values the file sets after the membership.
        $this->travel(1)->minutes();
        $team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        PersonFields::setAppliesTo($this->since, 'groups', [$team->id]);
        app(PeopleImporter::class)->import([$this->row('Dan', ['groups' => 'Team', 'field:Member since' => '2003-03-03']), $this->row('Eve', ['groups' => 'Team'])], 'list');
        $this->assertSame(['2003-03-03', '2027-01-01'], [$this->date($of('Dan')), $this->date($of('Eve'))]);
    }

    /** The memberships are on the page of the person: one that is added while the form is open fills in a date the form does not know. */
    public function test_a_page_that_was_opened_before_does_not_take_the_date_away(): void
    {
        $this->actingAs($this->administrator())->withSession(['two_factor_passed' => true]);
        $ann = Person::factory()->create(['first_name' => 'Ann']);
        $page = Livewire::test(EditPerson::class, ['record' => $ann->getRouteKey()]);
        Memberships::add($ann, $this->member, '2027-03-01');
        $page->fillForm(['city' => 'Graz'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Graz', '2027-03-01'], [$ann->refresh()->city, $this->date($ann)]);

        // Emptied on purpose, and typed.
        $empty = fn (?string $date) => Livewire::test(EditPerson::class, ['record' => $ann->getRouteKey()])->set('data.person_fields.f'.$this->since->id, $date)->call('save')->assertHasNoFormErrors();
        $empty(null);
        $this->assertNull($this->date($ann));
        // Typed in by mistake, saved, and taken back on the same page.
        $page = $empty('2020-01-01');
        $this->assertSame('2020-01-01', $this->date($ann));
        $page->set('data.person_fields.f'.$this->since->id, null)->call('save')->assertHasNoFormErrors();
        $this->assertNull($this->date($ann));
        $empty('2020-01-01');

        // In the portal a date that fills itself in can be changed and emptied – an empty field only when it was not empty on the page that sends it.
        $this->since->update(['portal' => 'editable']);
        $save = fn (string $date, bool $filled = false): array => app(PortalFields::class)->save($ann, [$this->since->id => $date], filled: $filled ? [(string) $this->since->id] : []);
        $this->assertSame([[], '2020-01-01'], [$save(''), $this->date($ann)]);
        $this->assertSame([[$this->since->key], '2021-02-03'], [$save('03.02.2021'), $this->date($ann)]);
        $this->assertSame([[$this->since->key], null], [$save('', filled: true), $this->date($ann)]);
        $user = self::loginAddress($ann->id, 'ann@example.org');
        $hidden = '<input type="hidden" name="fields_filled[]" value="'.$this->since->id.'">';
        $this->actingAs($user)->get('/portal/profile')->assertOk()->assertDontSeeHtml($hidden);
        $save('03.02.2021');
        $this->get('/portal/profile')->assertOk()->assertSeeHtml($hidden);
    }

    public function test_what_somebody_writes_in_a_membership_application_counts(): void
    {
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Application questions']);
        $questions->fields()->create(['key' => 'since', 'type' => 'person_field', 'label' => 'Member since', 'options' => ['person_field' => $this->since->key], 'sort' => 10]);
        PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join us', 'active' => true, 'needs_approval' => false, 'form_id' => $questions->id, 'membership_type_id' => $this->member->id]);
        $this->travelTo('2027-06-30 22:30:00');
        config(['kasmin.timezone' => 'Europe/Vienna']);
        foreach (['Robin' => '2015-09-01', 'Sam' => ''] as $first => $since) {
            Mail::fake();
            $this->post('/f/join', ['first_name' => $first, 'last_name' => 'Example', 'email' => strtolower($first).'@example.org', 'birth_date' => '1990-05-05', 'privacy' => '1', 'values' => ['since' => $since]])->assertSessionHasNoErrors();
            $this->post('/confirm/'.$this->confirmToken())->assertOk();
        }
        $this->assertSame('2015-09-01', $this->date(Person::query()->where('first_name', 'Robin')->sole()));
        $this->assertSame('2027-07-01', $this->date(Person::query()->where('first_name', 'Sam')->sole()), 'the membership begins today, in the time zone of the installation');
    }
}
