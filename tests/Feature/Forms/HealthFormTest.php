<?php

namespace Tests\Feature\Forms;

use App\Models\AuditEvent;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Person;
use App\Models\Role;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\EmergencyContacts;
use App\Support\People\Guardianships;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

class HealthFormTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Form $healthForm;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
    }

    /** @return array{0: Person, 1: Person, 2: Person} login (the legal guardian), child, legal guardian */
    private function family(int $childAge = 10): array
    {
        $guardian = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example']);
        $guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 660 1234567']);
        $user = self::loginAddress($guardian->id, 'robin@example.org');
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Example', 'birth_date' => now()->subYears($childAge)->subDay()]);
        app(Guardianships::class)->add($child, $guardian, 'test');

        return [$user, $child, $guardian];
    }

    /** @return array<string, mixed> */
    private function answers(): array
    {
        return [
            'diet' => 'Vegetarian', 'intolerances' => 'None', 'allergies' => self::yes('Peanuts'), 'medical_needs' => 'None',
            'tetanus' => '2024', 'tbe' => 'unknown', 'swimmer' => 'yes', 'photos_internal' => 'yes', 'photos_public' => 'no',
            'medication' => 'Antihistamine, 1 tablet if stung, given by the camp leader',
            'notes' => 'Afraid of the dark',
        ];
    }

    public function test_default_forms_are_installed_with_help_texts(): void
    {
        $this->assertSame(15, $this->healthForm->max_age);
        $this->assertGreaterThanOrEqual(14, $this->healthForm->fields->count());
        // No severity of the allergy, medication as one free text, vaccinations as years since birth.
        $this->assertNull($this->healthForm->fields->firstWhere('key', 'allergy_severity'));
        $this->assertSame(['text', ['multiline' => true]], [$this->healthForm->fields->firstWhere('key', 'medication')?->type, $this->healthForm->fields->firstWhere('key', 'medication')?->options]);
        $this->assertSame(['year_since_birth', 'year_since_birth'], [$this->healthForm->fields->firstWhere('key', 'tetanus')?->type, $this->healthForm->fields->firstWhere('key', 'tbe')?->type]);
        $this->assertTrue($this->healthForm->fields->every(fn (FormField $f) => $f->helpText() !== null));
        $this->assertSame(1, Form::query()->count(), 'N11 (46): no second form');
    }

    public function test_validation_rejects_invalid_vaccination_years(): void
    {
        $rules = app(Forms::class)->rules($this->healthForm, Person::factory()->create(['birth_date' => '2015-02-02']));
        $this->assertTrue(validator(['values' => $this->answers()], $rules)->passes());
        $this->assertFalse(validator(['values' => ['tetanus' => '13.13.2017'] + $this->answers()], $rules)->passes());
        $this->assertFalse(validator(['values' => array_diff_key($this->answers(), ['allergies' => 1])], $rules)->passes());
    }

    public function test_versions_status_prefill_and_confidential_audit(): void
    {
        [, $child] = $this->family();
        $forms = app(Forms::class);
        $this->assertSame('missing', $forms->status($this->healthForm, $child));

        $forms->save($this->healthForm, $child, $this->answers(), null);
        $this->assertSame('confirmed', $forms->status($this->healthForm, $child));

        // Values are encrypted in the database and never in the audit log.
        $raw = (string) DB::table('form_responses')->value('values');
        $this->assertStringNotContainsString('Peanuts', $raw);
        $this->assertStringNotContainsString('Peanuts', (string) json_encode(AuditEvent::query()->get()->toArray()));

        $this->travel(366)->days();
        $this->assertSame('expired', $forms->status($this->healthForm, $child));
        $prefill = $forms->prefill($this->healthForm, $child);
        $allergies = $this->healthForm->fields()->where('key', 'allergies')->sole();
        $this->assertSame(self::chosen($allergies, 'Yes, namely:', 'Peanuts'), $prefill['allergies']);
        // "Other important information" is prefilled as well.
        $this->assertSame('Afraid of the dark', $prefill['notes']);

        $forms->save($this->healthForm, $child, ['allergies' => self::yes('Peanuts, bee stings')] + $prefill, null);
        $latest = $forms->current($this->healthForm, $child);
        $this->assertNotNull($latest);
        $this->assertContains('allergies', $latest->changed_keys ?? []);
        $this->assertSame(2, DB::table('form_responses')->count());
    }

    /** Every answer is prefilled again, also a year later and also when it was changed without a confirmation. */
    public function test_every_answer_is_prefilled_again_in_the_next_year(): void
    {
        [, $child] = $this->family();
        $forms = app(Forms::class);
        $forms->save($this->healthForm, $child, $this->answers(), null);

        $this->travel(366)->days();
        $this->assertSame('expired', $forms->status($this->healthForm, $child));
        $this->assertSame('Afraid of the dark', $forms->prefill($this->healthForm, $child)['notes'] ?? null);

        // A change without a confirmation (administration, REST/MCP) keeps the note as well.
        $current = $forms->current($this->healthForm, $child);
        $this->assertNotNull($current);
        $forms->save($this->healthForm, $child, ['allergies' => self::yes('Pollen, dust')] + $current->values, null, false);
        $prefill = $forms->prefill($this->healthForm, $child);
        $this->assertSame('Afraid of the dark', $prefill['notes'] ?? null);
        $this->assertSame('Pollen, dust', data_get($prefill, 'allergies.text'));
    }

    public function test_health_form_does_not_apply_from_the_age_limit(): void
    {
        [$user, $child] = $this->family(childAge: 16);
        $this->assertSame('not_applicable', app(Forms::class)->status($this->healthForm, $child));
        $this->actingAs($user)->get('/portal/children/'.$child->public_id.'/forms/'.self::formId('health_form'))->assertNotFound();
    }

    public function test_emergency_contacts_start_with_the_legal_guardians_and_apply_to_their_children(): void
    {
        [$user, $child, $guardian] = $this->family();
        // 0.34.1: a name without a phone number is refused, not left out without a word; empty rows are left out.
        $this->actingAs($user)->from('/portal/emergency-contacts')->post('/portal/emergency-contacts', [
            'contacts' => [['name' => 'Alex Grand', 'relation' => 'grandparent', 'phone' => '+43 1 234'], ['name' => 'No phone', 'phone' => '']],
        ])->assertRedirect('/portal/emergency-contacts')->assertSessionHasErrors(['contacts.1.phone' => __('forms.contact_phone_missing')]);
        $this->post('/portal/emergency-contacts', ['contacts' => [['name' => '', 'phone' => '+43 1 234']], 'children' => [$child->public_id => [['name' => 'No phone', 'phone' => '']]]])
            ->assertSessionHasErrors(['contacts.0.name' => __('forms.contact_name_missing'), 'children.'.$child->public_id.'.0.phone' => __('forms.contact_phone_missing')]);
        $this->assertSame([], $guardian->emergencyContacts()->pluck('name')->all());
        $this->post('/portal/emergency-contacts', [
            'contacts' => [['name' => 'Alex Grand', 'relation' => 'grandparent', 'phone' => '+43 1 234'], ['name' => '', 'phone' => '']],
        ])->assertRedirect('/portal');
        $this->assertSame(['Alex Grand'], $guardian->emergencyContacts()->pluck('name')->all(), 'empty rows are left out');
        $this->get('/portal/emergency-contacts')->assertOk()->assertSee('Alex Grand');

        // A note the administration wrote is for the administration only: the portal neither shows nor changes it, and it
        // stays when the person saves the contacts again – also with a changed phone number; a note sent along is ignored.
        $guardian->emergencyContacts()->update(['note' => 'Only in the afternoon']);
        $this->get('/portal/emergency-contacts')->assertOk()->assertDontSee('Only in the afternoon')->assertDontSeeHtml('[note]');
        $this->post('/portal/emergency-contacts', ['contacts' => [['name' => 'Alex Grand', 'relation' => 'grandparent', 'phone' => '+43 1 999', 'note' => 'Changed in the portal'], ['name' => 'Pat New', 'phone' => '+43 1 555', 'note' => 'Mine']]])->assertRedirect('/portal');
        $this->assertSame(['Only in the afternoon', null], $guardian->emergencyContacts()->orderBy('sort')->pluck('note')->all());
        $this->post('/portal/emergency-contacts', ['contacts' => [['name' => 'Alex Grand', 'relation' => 'grandparent', 'phone' => '+43 1 234']]])->assertRedirect('/portal');
        $this->assertSame(['Only in the afternoon'], $guardian->emergencyContacts()->pluck('note')->all());

        $forms = app(Forms::class);
        $contacts = $forms->emergencyContacts($child);
        $this->assertSame('Robin Example', $contacts[0]['name']);
        $this->assertSame('+43 660 1234567', $contacts[0]['phone']);
        $this->assertSame('Alex Grand', $contacts[1]['name']);

        // They apply to every child of the person who entered them, and not to other children.
        $sibling = Person::factory()->create(['first_name' => 'Lou', 'birth_date' => now()->subYears(8)]);
        app(Guardianships::class)->add($sibling, $guardian, 'portal'); // the guardian adds its own child in the portal
        $this->assertSame(['Robin Example', 'Alex Grand'], array_column($forms->emergencyContacts($sibling), 'name'));
        $this->assertSame([], $forms->emergencyContacts(Person::factory()->create(['birth_date' => now()->subYears(8)])));

        // The own contacts of the child come after the legal guardians; a contact entered twice appears once.
        app(EmergencyContacts::class)->replace($child, [['name' => 'alex grand', 'phone' => '+43 1 234'], ['name' => 'Pat Neighbour', 'phone' => '+43 1 555']], 'test');
        $this->assertSame(['Robin Example', 'alex grand', 'Pat Neighbour'], array_column($forms->emergencyContacts($child), 'name'));
    }

    /**
     * The phone number stays required. A stored contact without one (the change to one legal guardian made the
     * other one a contact with an e-mail address only) is a task on the start page of the portal and is marked on the page,
     * which asks for the number when the contacts are saved again.
     */
    public function test_a_contact_without_a_phone_number_is_asked_for_it(): void
    {
        [$user, $child] = $this->family();
        $child->emergencyContacts()->create(['name' => 'Sam Example', 'relation' => 'legal guardian', 'phone' => '', 'email' => 'sam@example.org', 'sort' => 0]);

        $this->actingAs($user)->get('/portal')->assertOk()->assertSee('Please add the phone number of the emergency contact Sam Example');
        $this->get('/portal/emergency-contacts')->assertOk()->assertSee('Please add a phone number: an emergency contact needs one.')
            ->assertSeeHtml('aria-describedby="children_'.$child->public_id.'_0_phone_missing"');
        $this->from('/portal/emergency-contacts')->post('/portal/emergency-contacts', [
            'contacts' => [], 'children' => [$child->public_id => [['name' => 'Sam Example', 'relation' => 'legal guardian', 'phone' => '', 'email' => 'sam@example.org']]],
        ])->assertRedirect('/portal/emergency-contacts')->assertSessionHasErrors('children.'.$child->public_id.'.0.phone');
        $this->assertSame('sam@example.org', $child->emergencyContacts()->sole()->email, 'nothing is lost');

        $this->post('/portal/emergency-contacts', [
            'contacts' => [], 'children' => [$child->public_id => [['name' => 'Sam Example', 'relation' => 'legal guardian', 'phone' => '+43 1 777', 'email' => 'sam@example.org']]],
        ])->assertRedirect('/portal');
        $this->get('/portal')->assertOk()->assertDontSee('Please add the phone number');
        $this->get('/portal/emergency-contacts')->assertOk()->assertDontSee('Please add a phone number');
    }

    public function test_guardian_fills_in_and_confirms_in_the_portal(): void
    {
        [$user, $child] = $this->family();
        $url = '/portal/children/'.$child->public_id.'/forms/'.self::formId('health_form');
        $this->actingAs($user)->get($url)->assertOk()->assertSee('Known allergies')->assertSee('Robin Example');
        $this->post($url, ['values' => $this->answers()])->assertRedirect('/portal/children/'.$child->public_id);
        $this->get('/portal/children/'.$child->public_id)->assertSee('Confirmed');

        // No confirmation with one click; the prefilled form is checked and confirmed at the bottom.
        $this->travel(400)->days();
        $this->get($url)->assertDontSee('Confirm unchanged')->assertSee('We have prefilled all existing information – please check it and confirm.')
            ->assertSee('Afraid of the dark')->assertSee('Save and confirm');
        $this->post($url.'/confirm')->assertNotFound();
        $this->post($url, ['values' => app(Forms::class)->prefill($this->healthForm, $child)])->assertRedirect('/portal/children/'.$child->public_id);
        $this->assertSame('confirmed', app(Forms::class)->status($this->healthForm, $child));
        $this->assertTrue(AuditEvent::query()->where('action', 'form.confirmed_unchanged')->exists());
    }

    public function test_only_the_health_officer_and_administrators_see_health_data_in_the_admin_interface(): void
    {
        [, $child] = $this->family();
        app(Forms::class)->save($this->healthForm, $child, $this->answers(), null);

        $make = function (string $role, string $email): Person {
            $person = Person::factory()->create();
            $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

            return self::loginAddress($person->id, $email);
        };
        // Filament checks the password hash of the session; these users are logged in directly in the test.
        $this->withoutMiddleware(AuthenticateSession::class);
        $board = $make('board', 'board@example.org');
        $health = $make('health_officer', 'safety@example.org');

        $this->actingAs($board)
            ->get('/admin/people/'.$child->id)->assertOk()->assertDontSee('Peanuts');
        $this->actingAs($health)
            ->get('/admin/people/'.$child->id)->assertOk()->assertSee('Health form');
        $this->assertTrue(AuditEvent::query()->where('action', 'form.viewed')->exists());
    }

    /** Portal addresses name a form by its number. */
    private static function formId(string $key): int
    {
        return (int) Form::query()->where('key', $key)->value('id');
    }
}
