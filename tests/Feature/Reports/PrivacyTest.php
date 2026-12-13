<?php

namespace Tests\Feature\Reports;

use App\Filament\Pages\PrivacyPage;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\Consent;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Invoice;
use App\Models\Participation;
use App\Models\Person;
use App\Models\RegistrationAnswer;
use App\Models\Role;
use App\Models\UpdateRun;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Mail\Notifier;
use App\Support\People\EmergencyContacts;
use App\Support\People\Guardianships;
use App\Support\Privacy\DataExport;
use App\Support\Privacy\Privacy;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    /** The copy of the data (Art. 15 GDPR) has the emergency contacts complete: also their e-mail address (P38, 0.44). */
    public function test_the_copy_of_the_data_has_the_email_address_of_an_emergency_contact(): void
    {
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(9)->toDateString()]);
        app(Guardianships::class)->add($kim, $sam, 'test');
        $kim->emergencyContacts()->create(['name' => 'Alex Ash', 'relation' => 'legal guardian', 'phone' => '+43 1 234', 'email' => 'alex@example.org', 'sort' => 0]);

        $export = app(DataExport::class)->for($sam);

        $this->assertSame([['name' => 'Alex Ash', 'relation' => 'legal guardian', 'phone' => '+43 1 234', 'email' => 'alex@example.org', 'note' => null]], $export['children'][0]['emergency_contacts']);
    }

    public function test_anonymisation_deletes_personal_data_and_keeps_statistics(): void
    {
        $person = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Ash', 'birth_date' => '2012-05-17']);
        $person->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org']);
        self::loginAddress($person->id, 'robin@example.org');
        $person->forceFill(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT'])->save();
        $person->emergencyContacts()->create(['name' => 'Alex Grand', 'phone' => '+43 1 234', 'sort' => 0]);
        $guardian = Person::factory()->create(['first_name' => 'Sam']);
        $person->guardians()->attach($guardian->id); // directly: the fixed date of birth is beyond the age of legal guardians some day
        $event = Event::query()->create(['title' => 'Camp 2025', 'starts_at' => '2025-08-01', 'ends_at' => '2025-08-08', 'status' => 'finished']);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => 'attended', 'registered_at' => '2025-01-01']);
        Consent::query()->create(['person_id' => $person->id, 'kind' => 'deletion_request', 'granted' => true, 'source' => 'mail_link']);

        $privacy = app(Privacy::class);
        $this->assertSame([$person->id], $privacy->openRequests()->pluck('id')->all());
        $plan = $privacy->plan($person);
        $this->assertSame(1, $plan['delete']['contact_points']);
        $this->assertSame(1, $plan['keep']['participations']['count']);

        $privacy->anonymise($person, 'request');
        $person->refresh();
        $this->assertNotNull($person->anonymised_at);
        $this->assertSame('Anonymised', $person->first_name);
        $this->assertSame('2012-01-01', $person->birth_date?->toDateString());
        $this->assertSame(0, $person->contactPoints()->count());
        $this->assertSame(['', null, null], [$person->addressLines(), $person->country, $person->emergencyContacts()->first()]);
        $this->assertSame(0, \DB::table('guardianships')->where('child_id', $person->id)->count());
        $this->assertNotNull($guardian->fresh(), 'the legal guardian stays');
        $this->assertFalse(self::canLogIn('robin@example.org'));
        $this->assertSame(1, $person->participations()->count());
        $this->assertSame([], $privacy->openRequests()->all());
        $this->assertTrue(AuditEvent::query()->where('action', 'privacy.anonymised')->exists());
    }

    public function test_anonymisation_also_cleans_copies_and_refuses_active_roles(): void
    {
        app(PeopleImporter::class)->import([['source_id' => '1', 'first_name' => 'Zoe', 'last_name' => 'Quill', 'email' => 'zoe@example.org', 'family' => 'f1', 'street' => 'Secret lane 1']], 'old');
        $person = Person::query()->where('last_name', 'Quill')->firstOrFail();
        $automation = Automation::query()->firstOrFail();
        $run = $automation->runs()->create(['status' => 'done', 'trigger' => 'manual', 'plan' => [['key' => 'a', 'label' => 'Offer to Zoe Quill']]]);
        app(Notifier::class)->event('registrations', 'Zoe Quill registered');
        $invoice = fn (int $years) => Invoice::query()->create(['payer_id' => $person->id, 'payer_name' => 'Zoe Quill', 'payer_address' => 'Secret lane 1', 'status' => 'paid', 'issued_on' => now()->subYears($years)->toDateString()]);
        [$old, $recent] = [$invoice(9), $invoice(2)];

        app(Privacy::class)->anonymise($person, 'request');

        $this->assertStringNotContainsString('Zoe', (string) json_encode($run->refresh()->plan));
        $this->assertSame(0, \DB::table('notification_events')->where('summary', 'like', '%Zoe%')->count());
        $this->assertSame(0, \DB::table('external_ids')->count());
        $this->assertSame(0, \DB::table('import_records')->where('model_type', Person::class)->count());
        $this->assertNull($old->refresh()->payer_address);
        $this->assertStringNotContainsString('Zoe', (string) $old->payer_name);
        $this->assertSame('Zoe Quill', $recent->refresh()->payer_name, 'kept within the retention period');
        $this->assertSame(0, Person::query()->where('street', 'Secret lane 1')->count());

        $board = Person::factory()->create();
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $this->expectException(\RuntimeException::class);
        app(Privacy::class)->anonymise($board, 'x');
    }

    /** N8 (240B): the reports of the update history lose the name and address of the person – and only those. */
    public function test_anonymisation_cleans_the_reports_of_the_update_history_and_nothing_of_others(): void
    {
        $zoe = Person::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Quill']);
        self::loginAddress($zoe, 'zoe.quill@example.org');
        $twin = Person::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Quill']);
        $other = Person::factory()->create(['first_name' => 'Max', 'last_name' => 'Muster']);
        self::loginAddress($other, 'max@example.org');
        [$z, $t, $o] = [$zoe->id, $twin->id, $other->id];
        $run = UpdateRun::query()->create(['from_version' => '1.0.0', 'to_version' => '1.1.0', 'kind' => 'manual', 'status' => 'done', 'finished_at' => now(), 'report' => [
            "3 people have a country that is not valid: Zoë Quil (#{$z}): XX, Zoe Quill (#{$t}): YY, Max Muster (#{$o}): ZZ",
            "Addresses: ZOE.QUILL@example.org: zoe quill (#{$z}); max@example.org: Max Muster (#{$o}); xzoe.quill@example.org.at: Max Muster (#{$o})",
            "Also ZOE QUILL wrote, and Zoe Quill (#{$t}) too, #{$z}0 is someone else: Zoe Quill (#{$z}0)",
        ]]);

        app(Privacy::class)->anonymise($zoe, 'request');

        $a = "Anonymised #{$z}";
        $this->assertSame([
            "3 people have a country that is not valid: {$a}: XX, Zoe Quill (#{$t}): YY, Max Muster (#{$o}): ZZ",
            "Addresses: {$a}: {$a}; max@example.org: Max Muster (#{$o}); xzoe.quill@example.org.at: Max Muster (#{$o})",
            "Also {$a} wrote, and Zoe Quill (#{$t}) too, #{$z}0 is someone else: Zoe Quill (#{$z}0)",
        ], $run->refresh()->report);
    }

    /** N8 (240B): an address another person has in another spelling stays – it is also theirs. */
    public function test_an_address_shared_in_another_spelling_stays_in_the_reports(): void
    {
        $zoe = Person::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Quill']);
        self::loginAddress($zoe, 'zoe@example.org');
        $other = Person::factory()->create(['first_name' => 'Max', 'last_name' => 'Muster']);
        \DB::table('contact_points')->insert(['person_id' => $other->id, 'type' => 'email', 'value' => 'Zoe@example.org', 'created_at' => now(), 'updated_at' => now()]);
        $run = UpdateRun::query()->create(['to_version' => '1.1.0', 'kind' => 'manual', 'status' => 'done', 'finished_at' => now(),
            'report' => ["2 addresses: zoe@example.org: Zoe Quill (#{$zoe->id}), Max Muster (#{$other->id})"]]);

        app(Privacy::class)->anonymise($zoe, 'request');

        $this->assertSame(["2 addresses: zoe@example.org: Anonymised #{$zoe->id}, Max Muster (#{$other->id})"], $run->refresh()->report);
    }

    public function test_answers_kept_for_the_family_move_on_and_the_children_of_an_anonymised_legal_guardian_have_none(): void
    {
        $alex = Person::factory()->create(['first_name' => 'Alex']);
        $sam = Person::factory()->create(['first_name' => 'Sam']);
        [$kim, $lou, $max] = [Person::factory()->create(['birth_date' => now()->subYears(10)]), Person::factory()->create(['birth_date' => now()->subYears(8)]), Person::factory()->create(['birth_date' => now()->subYears(7)])];
        foreach ([[$kim, $sam], [$lou, $alex]] as [$child, $guardian]) {
            app(Guardianships::class)->add($child, $guardian, 'test');
        }

        // Answers to the family questions are kept at the child they were first given for.
        $form = Form::query()->create(['key' => 'camp_questions', 'kind' => 'registration', 'name' => ['en' => 'Questions', 'de' => 'Fragen']]);
        $camp = Event::query()->create(['title' => 'Camp', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addWeek(), 'status' => 'open']);
        $weekend = Event::query()->create(['title' => 'Weekend', 'starts_at' => now()->addMonths(2), 'ends_at' => now()->addMonths(2)->addDays(2), 'status' => 'open']);
        foreach ([[$kim, $camp], [$lou, $camp], [$lou, $weekend]] as [$child, $event]) {
            Participation::query()->create(['event_id' => $event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        }
        $answer = fn (Event $event) => RegistrationAnswer::query()->create(['event_id' => $event->id, 'form_id' => $form->id, 'person_id' => $lou->id, 'form_version' => 1, 'values' => ['heard' => 'friends']]);
        [$inCamp, $inWeekend] = [$answer($camp), $answer($weekend)];
        app(Guardianships::class)->add($max, $alex, 'test');
        Participation::query()->create(['event_id' => $camp->id, 'person_id' => $max->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);

        app(Privacy::class)->anonymise($lou, 'request');
        $this->assertSame($max->id, $inCamp->refresh()->person_id, 'to another child of the same legal guardian in the event (P38)');
        $this->assertSame(0, RegistrationAnswer::query()->where('person_id', $kim->id)->count(), 'never to a child of another legal guardian');
        $this->assertNull(RegistrationAnswer::query()->find($inWeekend->id), 'no other child of the family takes part');

        // Review 0.44, 4B: the legal guardian of a child is not anonymised – the child would have none; the message names it and
        // the way. Once the administration ended (or changed) the guardianship, it is.
        try {
            app(Privacy::class)->anonymise($alex, 'request');
            $this->fail('anonymised a legal guardian of a child');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('still the legal guardian of '.$max->fullName(), $e->getMessage());
            $this->assertStringContainsString('Change the legal guardian', $e->getMessage());
        }
        $this->assertNull($alex->refresh()->anonymised_at);
        app(Guardianships::class)->end($max, $alex, 'test');
        $this->assertSame([], app(Privacy::class)->refusals($alex->refresh()));
        app(Privacy::class)->anonymise($alex, 'request');
        $this->assertNotNull($alex->refresh()->anonymised_at);
        $this->assertSame($sam->id, Guardianships::guardianId($kim->id));
    }

    /** Review 0.44, 4B: REST and MCP refuse it the same way; the preview names the reason; the admin page shows it instead of the button. */
    public function test_rest_mcp_and_the_page_refuse_a_legal_guardian_of_children(): void
    {
        $alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        foreach (['Kim' => 10, 'Lou' => 8] as $name => $age) {
            app(Guardianships::class)->add(Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => now()->subYears($age)]), $alex, 'test');
        }
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($admin->id, 'ada@example.org');
        $token = ApiToken::issue($admin, 'test', ['privacy:write'])['plain'];

        $preview = $this->withToken($token)->postJson('/api/v1/people/'.$alex->public_id.'/anonymise', ['preview' => true])->assertOk();
        $this->assertSame(['This person is still the legal guardian of Kim Ash, Lou Ash. The children would have no legal guardian afterwards. '
            .'First enter another legal guardian on the page of each child (“Change the legal guardian”), then anonymise.'], $preview->json('data.refused'));
        $this->withToken($token)->postJson('/api/v1/people/'.$alex->public_id.'/anonymise', ['reason' => 'request'])->assertStatus(422)
            ->assertJsonPath('reasons.0', $preview->json('data.refused.0'));
        $this->assertNull($alex->refresh()->anonymised_at);

        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(PrivacyPage::class)->call('review', $alex->id)->assertSee('still the legal guardian of Kim Ash, Lou Ash')->assertDontSeeHtml('wire:click="anonymise"')
            ->call('anonymise')->assertNotified();
        $this->assertNull($alex->refresh()->anonymised_at);
    }

    /**
     * Review 0.44, 8B: an emergency contact made from a person (the other legal guardian) stays linked to it – also when the
     * contacts are saved again; the copy of the data of the person shows it, and anonymising the person removes it at the child
     * and tells the administration without naming the person. The update links the contacts of the change to one legal guardian.
     */
    public function test_an_emergency_contact_made_from_a_person_goes_with_its_anonymisation(): void
    {
        $alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Birch']);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(9)]);
        app(Guardianships::class)->add($kim, $sam, 'test');
        app(Guardianships::class)->change($kim, $alex, 'test'); // Sam was the legal guardian until yesterday
        $kim->emergencyContacts()->create(['name' => 'Sam Birch', 'relation' => 'legal guardian', 'phone' => '+43 1 200', 'email' => 'sam@example.org', 'sort' => 0]);
        $kim->emergencyContacts()->create(['name' => 'Gran Ash', 'relation' => 'grandparent', 'phone' => '+43 1 300', 'sort' => 1]);

        $migration = require database_path('migrations/2028_01_30_000400_link_emergency_contacts_to_their_person.php');
        if (! is_object($migration) || ! method_exists($migration, 'up')) {
            $this->fail('no migration');
        }
        $migration->up();
        $this->assertSame([$sam->id, null], $kim->emergencyContacts()->orderBy('sort')->pluck('from_person_id')->all());

        // Saved again (portal, person page, REST, MCP): the link stays with the same contact, also with a new phone number.
        app(EmergencyContacts::class)->replace($kim, [['name' => 'Gran Ash', 'phone' => '+43 1 300'], ['name' => 'Sam Birch', 'relation' => 'legal guardian', 'phone' => '+43 1 999', 'email' => 'sam@example.org']], 'portal');
        $this->assertSame([null, $sam->id], $kim->emergencyContacts()->orderBy('sort')->pluck('from_person_id')->all());

        $this->assertSame([['child' => 'Kim Ash', 'name' => 'Sam Birch', 'relation' => 'legal guardian', 'phone' => '+43 1 999', 'email' => 'sam@example.org']],
            app(DataExport::class)->for($sam)['emergency_contact_of']);
        $this->assertSame(1, app(Privacy::class)->plan($sam)['delete']['emergency_contacts']);

        app(Privacy::class)->anonymise($sam, 'request');
        $this->assertSame(['Gran Ash'], $kim->emergencyContacts()->pluck('name')->all());
        $notice = \DB::table('notification_events')->where('topic', 'safety_updates')->sole();
        $this->assertSame('An emergency contact of Kim Ash was removed: the person was anonymised. Please ask Alex Ash (legal guardian) for another one.', $notice->summary);
        $this->assertStringNotContainsString('Sam', $notice->summary);
    }

    public function test_retention_deletes_old_safety_sheets_only(): void
    {
        $form = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $old = Person::factory()->create(['birth_date' => now()->subYears(20)]);
        $recent = Person::factory()->create(['birth_date' => now()->subYears(10)]);
        $past = Event::query()->create(['title' => 'Camp old', 'starts_at' => now()->subYears(8), 'ends_at' => now()->subYears(8)->addWeek(), 'status' => 'finished']);
        $last = Event::query()->create(['title' => 'Camp last', 'starts_at' => now()->subYear(), 'ends_at' => now()->subYear()->addWeek(), 'status' => 'finished']);
        foreach ([[$old, $past], [$recent, $last]] as [$p, $e]) {
            Participation::query()->create(['event_id' => $e->id, 'person_id' => $p->id, 'role_key' => 'child', 'status' => 'attended', 'registered_at' => $e->starts_at]);
            FormResponse::query()->create(['form_id' => $form->id, 'person_id' => $p->id, 'form_version' => 1, 'values' => encrypt(json_encode([]))]);
        }
        $plan = app(Privacy::class)->retentionPlan();
        $this->assertSame([$old->id], array_map(fn ($e) => $e['person']->id, $plan));
        $this->assertSame(1, app(Privacy::class)->runRetention());
        $this->assertSame(0, FormResponse::query()->where('person_id', $old->id)->count());
        $this->assertSame(1, FormResponse::query()->where('person_id', $recent->id)->count());
    }

    public function test_admin_pages(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($person->id, 'admin@example.org');
        foreach (['/admin/privacy', '/admin/audit-events', '/admin/consents'] as $page) {
            $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get($page)->assertOk();
        }
    }
}
