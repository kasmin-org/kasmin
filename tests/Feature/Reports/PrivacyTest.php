<?php

namespace Tests\Feature\Reports;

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
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Mail\Notifier;
use App\Support\People\Guardianships;
use App\Support\Privacy\Privacy;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->assertSame(['', null, null, null], [$person->addressLines(), $person->country, $person->payer_id, $person->emergencyContacts()->first()]);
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

    public function test_answers_kept_for_the_family_and_the_payer_move_on(): void
    {
        $alex = Person::factory()->create(['first_name' => 'Alex']);
        $sam = Person::factory()->create(['first_name' => 'Sam']);
        [$kim, $lou, $max] = [Person::factory()->create(['birth_date' => now()->subYears(10)]), Person::factory()->create(['birth_date' => now()->subYears(8)]), Person::factory()->create(['birth_date' => now()->subYears(7)])];
        foreach ([[$kim, $alex], [$kim, $sam], [$lou, $alex]] as [$child, $guardian]) {
            app(Guardianships::class)->add($child, $guardian, 'test');
        }
        $this->assertSame([$alex->id, $alex->id], [$kim->payer_id, $lou->payer_id]);

        // Answers to the family questions are kept at the child they were first given for.
        $form = Form::query()->create(['key' => 'camp_questions', 'kind' => 'registration', 'name' => ['en' => 'Questions', 'de' => 'Fragen']]);
        $camp = Event::query()->create(['title' => 'Camp', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addWeek(), 'status' => 'open']);
        $weekend = Event::query()->create(['title' => 'Weekend', 'starts_at' => now()->addMonths(2), 'ends_at' => now()->addMonths(2)->addDays(2), 'status' => 'open']);
        foreach ([[$kim, $camp], [$lou, $camp], [$lou, $weekend]] as [$child, $event]) {
            Participation::query()->create(['event_id' => $event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        }
        $answer = fn (Event $event) => RegistrationAnswer::query()->create(['event_id' => $event->id, 'form_id' => $form->id, 'person_id' => $lou->id, 'form_version' => 1, 'values' => ['heard' => 'friends']]);
        [$inCamp, $inWeekend] = [$answer($camp), $answer($weekend)];

        // 0.34.1: never to a half sibling (Kim also has Sam): only to a child with the same legal guardians (Q1).
        $half = RegistrationAnswer::query()->create(['event_id' => $camp->id, 'form_id' => $form->id, 'person_id' => $lou->id, 'form_version' => 1, 'values' => ['heard' => 'radio']]);
        app(Guardianships::class)->add($max, $alex, 'test');
        Participation::query()->create(['event_id' => $camp->id, 'person_id' => $max->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);

        app(Privacy::class)->anonymise($lou, 'request');
        $this->assertSame($max->id, $inCamp->refresh()->person_id, 'to another child of the family in the event with the same legal guardians');
        $this->assertSame($max->id, $half->refresh()->person_id);
        $this->assertSame(0, RegistrationAnswer::query()->where('person_id', $kim->id)->count(), 'never to the half sibling');
        $this->assertNull(RegistrationAnswer::query()->find($inWeekend->id), 'no other child of the family takes part');

        // Who paid is anonymised: the next legal guardian pays.
        app(Privacy::class)->anonymise($alex, 'request');
        $this->assertSame($sam->id, $kim->refresh()->payer_id);
        $this->assertSame([$sam->id], Guardianships::guardianIds($kim->id));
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
