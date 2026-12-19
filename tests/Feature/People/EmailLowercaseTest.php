<?php

namespace Tests\Feature\People;

use App\Models\ApiToken;
use App\Models\EmailChange;
use App\Models\EmergencyContact;
use App\Models\Event;
use App\Models\Form;
use App\Models\MailAccount;
use App\Models\Organisation;
use App\Models\Person;
use App\Models\Role;
use App\Models\SenderProfile;
use App\Support\Auth\Logins;
use App\Support\Forms\Forms;
use App\Support\Import\PeopleImporter;
use App\Support\Input\EmailAddress;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * N6: every e-mail address is stored in small letters (with the trimming and NFC of N3) – on every way in, in one place
 * (EmailAddress, the model trait NormalisesEmails, Settings::EMAILS, Forms::save()). The login and the search still find an
 * address however it is typed.
 */
class EmailLowercaseTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person, 'ada@example.org', young: false);
    }

    /** @param  array<string, mixed>  $arguments */
    private function mcp(string $token, string $tool, array $arguments): void
    {
        $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]]);
        $this->assertFalse((bool) $answer->json('result.isError'), (string) json_encode($answer->json('result.content.0.text')));
    }

    public function test_one_spelling_in_small_letters_trimmed_and_in_nfc(): void
    {
        $this->assertSame('max.muster@example.org', EmailAddress::normalise(" Max.Muster@Example.ORG \u{200B}"));
        $this->assertSame('änne.groß@example.org', EmailAddress::normalise('ÄNNE.Groß@Example.org'), 'ß stays ß, Ä becomes ä');
        $this->assertSame('ß@example.org', EmailAddress::normalise("\u{1E9E}@example.org"), 'the capital ẞ becomes ß');
        $this->assertSame("j\u{00FC}rgen@example.org", EmailAddress::normalise("J\u{0075}\u{0308}rgen@Example.org"), 'a combining umlaut becomes the precomposed one');
        $this->assertNull(EmailAddress::value(null));
    }

    public function test_the_address_of_a_person_on_every_way_and_the_login_ignores_capitals(): void
    {
        // Model (portal, public forms, sign-up and the admin interface all write Person::$email or the contact point).
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $kim->fill(['email' => ' Kim.Ash@Example.ORG '])->save();
        $this->assertSame('kim.ash@example.org', $kim->refresh()->email);
        $this->assertTrue(Logins::find('KIM.ASH@example.org')?->is($kim), 'the login finds the address however it is typed');
        $this->assertTrue(Logins::takenByOther('Kim.Ash@EXAMPLE.org', $this->admin->id));

        // REST and MCP: the same request, the same result.
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($this->admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $lou = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $this->withToken($token)->postJson('/api/v1/people', ['first_name' => 'Ola', 'last_name' => 'Fir', 'email' => 'Ola.Fir@Example.ORG'])->assertCreated()
            ->assertJsonPath('data.email', 'ola.fir@example.org');
        $this->withToken($token)->patchJson("/api/v1/people/{$kim->public_id}", ['email' => 'KIM@Example.org'])->assertOk();
        $this->mcp($token, 'update_person', ['id' => $lou->public_id, 'email' => 'LOU@Example.org']);
        $this->assertSame(['kim@example.org', 'lou@example.org'], [$kim->refresh()->email, $lou->refresh()->email]);
        // Another person's address in other letters is still refused.
        $this->withToken($token)->patchJson("/api/v1/people/{$lou->public_id}", ['email' => 'Kim@EXAMPLE.org'])->assertUnprocessable()->assertJsonValidationErrors('email');

        // Import.
        $this->actingAs($this->admin);
        app(PeopleImporter::class)->import([['first_name' => 'Pat', 'last_name' => 'Fir', 'email' => 'Pat.Fir@Example.org', 'source_id' => 'p1']], 'test');
        $this->assertSame('pat.fir@example.org', Person::query()->where('first_name', 'Pat')->sole()->email);
    }

    public function test_the_other_addresses_organisation_sender_settings_event_emergency_contacts_form_answers(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($this->admin, 'assistant', ['people:read', 'people:write', 'finance:read', 'finance:write', 'settings:write', 'mail:read'], true)['plain'];

        // Organisations: REST and MCP alike.
        $this->withToken($token)->postJson('/api/v1/organisations', ['name' => 'Tent Ltd', 'is_supplier' => true, 'email' => 'Office@Tent.EXAMPLE'])->assertCreated()
            ->assertJsonPath('data.email', 'office@tent.example');
        $this->mcp($token, 'create_organisation', ['name' => 'Bus Ltd', 'is_supplier' => true, 'email' => 'Office@Bus.EXAMPLE']);
        $this->assertSame(['office@bus.example', 'office@tent.example'], Organisation::query()->orderBy('email')->pluck('email')->all());

        // Settings: the address of the organisation (REST, MCP) and of the mail test mode.
        $this->withToken($token)->patchJson('/api/v1/settings', ['organisation_email' => 'Info@Camp.EXAMPLE'])->assertOk();
        $this->assertSame('info@camp.example', Settings::get('organisation_email'));
        $this->mcp($token, 'update_settings', ['organisation_email' => 'Team@Camp.EXAMPLE']);
        Settings::flush();
        $this->assertSame('team@camp.example', Settings::get('organisation_email'));
        Settings::set('mail_test_address', ' Test@Camp.EXAMPLE ');
        $this->assertSame('test@camp.example', Settings::get('mail_test_address'));

        // The sender and its reply-to address.
        $account = MailAccount::query()->create(['name' => 'Office', 'smtp_host' => 'smtp.example.org', 'smtp_username' => 'office', 'smtp_password' => 'secret']);
        $id = $this->withToken($token)->postJson('/api/v1/sender-profiles', ['name' => 'Office', 'from_name' => 'Camp', 'from_address' => 'Office@Camp.EXAMPLE', 'mail_account' => $account->id])
            ->assertCreated()->json('data.id');
        $this->assertIsInt($id);
        $this->withToken($token)->patchJson("/api/v1/sender-profiles/$id", ['reply_to' => 'Reply@Camp.EXAMPLE'])->assertOk()->assertJsonPath('data.reply_to', 'reply@camp.example');
        $this->assertSame(['office@camp.example', 'reply@camp.example'], [SenderProfile::query()->sole()->from_address, SenderProfile::query()->sole()->reply_to]);

        // The contact address of an event, emergency contacts (model and REST), a pending change of an address.
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open', 'contact_email' => 'Leitung@Camp.EXAMPLE']);
        $this->assertSame('leitung@camp.example', $event->refresh()->contact_email);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2015-01-01']);
        $health = ApiToken::issue($this->admin, 'test', ['people:read', 'people:write', 'health:read', 'health:write'])['plain'];
        $this->withToken($health)->putJson('/api/v1/people/'.$kim->public_id.'/emergency-contacts', ['contacts' => [['name' => 'Alex Ash', 'phone' => '+43 5', 'email' => 'Alex@Example.ORG']]])
            ->assertOk()->assertJsonPath('data.own.0.email', 'alex@example.org');
        $contact = EmergencyContact::query()->sole();
        $contact->update(['email' => 'ÄLEX@Example.org']);
        $this->assertSame('älex@example.org', $contact->refresh()->email);
        $change = EmailChange::query()->create(['person_id' => $kim->id, 'token_hash' => str_repeat('a', 64), 'email' => 'New@Example.ORG', 'expires_at' => now()->addHour()]);
        $this->assertSame('new@example.org', $change->refresh()->email);

        // A form field of the type "email" and the address of a contact in a list of a form.
        $form = Form::query()->create(['key' => 'contact', 'name' => 'Contact', 'kind' => 'person']);
        $form->fields()->create(['key' => 'mail', 'label' => 'Mail', 'type' => 'email', 'sort' => 1]);
        $response = app(Forms::class)->save($form->load('fields'), $kim, ['mail' => 'Answer@Example.ORG'], null);
        $this->assertSame('answer@example.org', $response->values['mail'] ?? null);
    }
}
