<?php

namespace Tests\Feature\Forms;

use App\Models\AuditEvent;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\EmergencyContacts;
use App\Support\People\Guardianships;
use App\Support\People\Relations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The safety sheet in the portal since package 02c: always prefilled and confirmed at the bottom, emergency contacts as a
 * numbered list with the legal guardian first (fixed), further contacts with relation suggestions, "add more" without
 * JavaScript.
 */
class SafetySheetPortalTest extends TestCase
{
    use RefreshDatabase;

    private Form $sheet;

    private Person $user;

    private Person $guardian;

    private Person $child;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        $this->guardian = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example', 'locale' => 'en']);
        $this->guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 660 1234567']);
        $this->guardian->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org', 'is_primary' => true, 'verified_at' => now()]);
        $this->user = self::loginAddress($this->guardian->id, 'robin@example.org');
        $this->child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Example', 'birth_date' => now()->subYears(10)]);
        app(Guardianships::class)->add($this->child, $this->guardian, 'test');
        $this->url = '/portal/children/'.$this->child->public_id.'/forms/'.$this->sheet->id;
    }

    /** @return array<string, mixed> */
    private function answers(): array
    {
        return ['diet' => 'none', 'intolerances' => FormField::NONE, 'allergies' => FormField::NONE, 'medical_needs' => FormField::NONE,
            'tetanus' => 'unknown', 'tbe' => 'no', 'swimmer' => 'yes', 'photos_internal' => 'yes', 'photos_public' => 'no'];
    }

    public function test_without_data_the_form_asks_to_fill_in_and_with_data_it_is_prefilled_and_confirmed_at_the_bottom(): void
    {
        $this->actingAs($this->user)->get($this->url)->assertOk()
            ->assertSee('Please fill in the form, check your information and confirm it at the very bottom.')
            ->assertDontSee('We have prefilled')->assertDontSee('Confirm unchanged');
        $this->post($this->url, ['values' => ['medication' => 'Inhaler, 2 puffs, mornings', 'notes' => 'Sleeps badly'] + $this->answers(), 'contacts_shown' => '1'])->assertSessionHasNoErrors();

        $this->travel(400)->days();
        $page = $this->get($this->url)->assertOk()->assertSee('We have prefilled all existing information – please check it and confirm.');
        $page->assertSee('Inhaler, 2 puffs, mornings')->assertSeeHtml('Sleeps badly');
        // The summary by e-mail is still offered at the bottom.
        $page->assertSeeHtml('name="summary"');

        // Confirmed unchanged by sending the prefilled form.
        $this->post($this->url, ['values' => app(Forms::class)->prefill($this->sheet, $this->child), 'contacts_shown' => '1', 'summary' => 'without_numbers'])->assertRedirect();
        $this->assertSame('confirmed', app(Forms::class)->status($this->sheet, $this->child));
        $this->assertSame(['form.confirmed_unchanged', 'form.summary_sent'], AuditEvent::query()->where('action', 'like', 'form.%')->latest('id')->limit(2)->pluck('action')->reverse()->values()->all());
        $this->assertSame(2, FormResponse::query()->count());
        $this->assertTrue(OutgoingMail::query()->exists(), 'thank-you mail with the summary');
    }

    public function test_emergency_contacts_are_a_numbered_list_with_the_legal_guardian_first_and_fixed(): void
    {
        $this->guardian->emergencyContacts()->create(['name' => 'Alex Grand', 'relation' => 'grandparent', 'phone' => '+43 1 234', 'sort' => 0]);
        $this->child->emergencyContacts()->create(['name' => 'Sam Other', 'relation' => 'legal guardian', 'phone' => '+43 1 999', 'email' => 'sam@example.org', 'note' => 'Afternoons', 'sort' => 0]);
        $page = $this->actingAs($this->user)->get($this->url)->assertOk();
        $page->assertSeeHtmlInOrder(['1. Robin Example (legal guardian)', '+43 660 1234567', 'robin@example.org', '2.', 'value="Sam Other"', '3.', 'value="Alex Grand"', '4.']);
        $page->assertDontSee('Afternoons'); // the note of the administration never reaches the portal (P44)
        // The person filling in is not an editable row; the e-mail address has only the GDPR help text.
        $page->assertDontSeeHtml('value="Robin Example"')->assertSee('Optional. Only needed so that the person can request access to their data (GDPR) without an ID document.')->assertDontSeeHtml('bus');
        // Relation: suggestions plus free text (a native datalist, also without JavaScript).
        $page->assertSeeHtml('list="contact_0_relation_list"')->assertSeeHtml('<option value="grandparent"></option>');
        $this->assertSame(['legal guardian', 'grandparent', 'relative', 'acquaintance', 'neighbour'], Relations::suggestions());
        // One child: no choice "for all my children"; the rows keep where they belong.
        $page->assertDontSee('Applies to all my children');

        $this->post($this->url, ['values' => $this->answers(), 'contacts_shown' => '1', 'contacts' => [
            ['name' => 'Sam Other', 'relation' => 'legal guardian', 'phone' => '+43 1 999', 'email' => 'sam@example.org', 'note' => 'Sent from the portal', 'all' => '0'],
            ['name' => 'Alex Grand', 'relation' => 'Godmother', 'phone' => '+43 1 234', 'all' => '1'],
            ['name' => 'Pat Neighbour', 'relation' => 'neighbour', 'phone' => '+43 1 555', 'all' => '1'],
            ['name' => '', 'phone' => '', 'all' => '1'],
        ]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['Alex Grand', 'Pat Neighbour'], $this->guardian->emergencyContacts()->orderBy('sort')->pluck('name')->all());
        $this->assertSame('Godmother', $this->guardian->emergencyContacts()->where('name', 'Alex Grand')->value('relation'), 'free text');
        $this->assertSame([['Sam Other', 'Afternoons']], $this->child->emergencyContacts()->get()->map(fn ($c) => [$c->name, $c->note])->all(), 'the note of the administration stays');
        $this->assertSame(['Robin Example', 'Sam Other', 'Alex Grand', 'Pat Neighbour'], array_column(app(Forms::class)->emergencyContacts($this->child), 'name'));

        // A name without a phone number is refused, nothing is saved.
        $this->post($this->url, ['values' => $this->answers(), 'contacts_shown' => '1', 'contacts' => [['name' => 'No Phone', 'phone' => '']]])
            ->assertSessionHasErrors('contacts.0.phone');
        $this->assertSame(2, $this->guardian->emergencyContacts()->count());
    }

    public function test_with_several_children_a_contact_applies_to_all_or_only_to_this_child(): void
    {
        $sibling = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Example', 'birth_date' => now()->subYears(8)]);
        app(Guardianships::class)->add($sibling, $this->guardian, 'test');
        $this->actingAs($this->user)->get($this->url)->assertSee('Applies to all my children');
        $this->post($this->url, ['values' => $this->answers(), 'contacts_shown' => '1', 'contacts' => [
            ['name' => 'Alex Grand', 'phone' => '+43 1 234', 'all' => '1'],
            ['name' => 'Kim Friend', 'phone' => '+43 1 777'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['Robin Example', 'Kim Friend', 'Alex Grand'], array_column(app(Forms::class)->emergencyContacts($this->child), 'name'));
        $this->assertSame(['Robin Example', 'Alex Grand'], array_column(app(Forms::class)->emergencyContacts($sibling), 'name'));
        // The sheet of the sibling is prefilled with the contact for all children.
        $this->get('/portal/children/'.$sibling->public_id.'/forms/'.$this->sheet->id)->assertSeeHtml('value="Alex Grand"')->assertDontSeeHtml('value="Kim Friend"');
    }

    public function test_add_more_works_without_javascript_and_keeps_everything_entered(): void
    {
        $page = $this->actingAs($this->user)->get($this->url)->assertOk();
        // One empty row is shown, the others wait hidden for the button (with JavaScript).
        $this->assertSame(1, substr_count($page->getContent() ?: '', '<li  data-contact-row>'));
        $page->assertSeeHtml('name="add_contact"')->assertSeeHtml('formnovalidate');

        $page->assertSeeHtml('name="contacts_visible" value="1"');
        // The browser sends every prepared row, the hidden ones too.
        $rows = array_fill(0, EmergencyContacts::MAX, ['name' => '', 'relation' => '', 'phone' => '', 'email' => '', 'note' => '', 'all' => '1']);
        $rows[0] = ['name' => 'Alex Grand', 'relation' => 'grandparent', 'phone' => '+43 1 234', 'all' => '1'];
        $this->post($this->url, ['values' => ['allergies' => 'Wasps'], 'contacts_shown' => '1', 'contacts_visible' => '1', 'add_contact' => '1', 'contacts' => $rows])
            ->assertRedirect($this->url)->assertSessionHas('contact_rows', 2);
        $this->assertSame(0, $this->guardian->emergencyContacts()->count(), 'nothing saved yet');
        $this->assertSame(0, FormResponse::query()->count());
        $page = $this->get($this->url)->assertSeeHtml('value="Alex Grand"')->assertSee('Wasps');
        $this->assertSame(2, substr_count($page->getContent() ?: '', '<li  data-contact-row>'), 'one more empty row');
    }

    public function test_an_adult_fills_in_its_own_contacts_starting_at_one(): void
    {
        $this->sheet->update(['applies_until_age' => null]);
        $this->guardian->update(['birth_date' => now()->subYears(40)]);
        $own = '/portal/children/'.$this->guardian->public_id.'/forms/'.$this->sheet->id;
        $this->actingAs($this->user)->get($own)->assertOk()->assertDontSeeHtml('data-contact-fixed')->assertSeeHtml('<legend class="px-1 text-sm font-medium">1.</legend>')->assertDontSee('Applies to all my children');
        $this->post($own, ['values' => $this->answers(), 'contacts_shown' => '1', 'contacts' => [['name' => 'Alex Grand', 'phone' => '+43 1 234']]])->assertSessionHasNoErrors();
        $this->assertSame(['Alex Grand'], $this->guardian->emergencyContacts()->pluck('name')->all());
    }

    public function test_saving_unchanged_contacts_writes_no_log_entry_and_too_many_are_refused(): void
    {
        $this->guardian->emergencyContacts()->create(['name' => 'Alex Grand', 'phone' => '+43 1 234', 'note' => 'Office only', 'sort' => 0]);
        $rows = app(EmergencyContacts::class)->sheetRows($this->child, $this->guardian);
        $this->assertSame([['name' => 'Alex Grand', 'relation' => '', 'phone' => '+43 1 234', 'email' => '', 'all' => true]], $rows, 'without the note (P44)');
        app(EmergencyContacts::class)->saveSheetRows($this->child, $this->guardian, $rows, 'portal');
        $this->assertFalse(AuditEvent::query()->where('action', 'person.emergency_contacts_changed')->exists());
        $this->assertSame('Office only', $this->guardian->emergencyContacts()->value('note'));

        $many = array_map(fn (int $i) => ['name' => 'Contact '.$i, 'phone' => '+43 1 '.$i, 'all' => '1'], range(1, EmergencyContacts::MAX + 1));
        $this->actingAs($this->user)->post($this->url, ['values' => $this->answers(), 'contacts_shown' => '1', 'contacts' => $many])->assertSessionHasErrors('contacts');
        $this->assertSame(1, $this->guardian->emergencyContacts()->count());
    }

    public function test_a_contact_of_the_child_hidden_as_a_duplicate_of_an_own_contact_stays_with_the_child(): void
    {
        // Entered twice before (on the page "Emergency contacts"): for all children and – with a note – for this child.
        $this->guardian->emergencyContacts()->create(['name' => 'Alex Grand', 'phone' => '+43 1 234', 'sort' => 0]);
        $this->child->emergencyContacts()->create(['name' => 'Sam Other', 'phone' => '+43 1 999', 'sort' => 0]);
        $this->child->emergencyContacts()->create(['name' => 'Alex Grand', 'phone' => '+43 1 234', 'email' => 'alex@example.org', 'note' => 'Only afternoons', 'sort' => 1]);
        $rows = app(EmergencyContacts::class)->sheetRows($this->child, $this->guardian);
        $this->assertSame(['Sam Other', 'Alex Grand'], array_column($rows, 'name'), 'shown once');

        // Confirmed unchanged: the contact of the child with its note stays, nothing is written.
        app(EmergencyContacts::class)->saveSheetRows($this->child, $this->guardian, $rows, 'portal');
        $this->assertSame([['Sam Other', null], ['Alex Grand', 'Only afternoons']], $this->child->emergencyContacts()->orderBy('sort')->get()->map(fn ($c) => [$c->name, $c->note])->all());
        $this->assertFalse(AuditEvent::query()->where('action', 'person.emergency_contacts_changed')->exists());

        // Removed from the sheet: gone for the child too.
        app(EmergencyContacts::class)->saveSheetRows($this->child, $this->guardian, [$rows[0]], 'portal');
        $this->assertSame(['Sam Other'], $this->child->emergencyContacts()->pluck('name')->all());
        $this->assertSame(0, $this->guardian->emergencyContacts()->count());
    }
}
