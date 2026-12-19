<?php

namespace Tests\Feature\Mail;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Resources\DocumentTemplates\DocumentTemplateResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Letters\LetterResource;
use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Models\ApiToken;
use App\Models\Invoice;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\Organisation;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Finance\Invoices;
use App\Support\Finance\Reminders;
use App\Support\Install\Defaults;
use App\Support\Mail\Letters;
use App\Support\Mail\Mailings;
use App\Support\People\CoreFields;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** N11 (34): "Use letters by post" – off by default; off, Kasmin only writes e-mails and says whom it does not reach. */
class LettersSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app()->setLocale('de');
        app(Defaults::class)->install('de');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
    }

    private function person(string $name, ?string $email = null, bool $byPost = false): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Muster', 'birth_date' => '1950-01-01', 'street' => 'Musterstraße 1', 'postal_code' => '1010', 'city' => 'Wien']);
        $person->forceFill(['postal_mail' => $byPost])->save();
        if ($email !== null) {
            $person->contactPoints()->create(['type' => 'email', 'value' => $email]);
        }

        return $person;
    }

    private function invoice(Person $payer): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single($payer, [['description' => 'Kurs', 'amount_cents' => 5000]]));
    }

    public function test_off_by_default_and_everything_about_letters_is_gone(): void
    {
        $this->assertFalse(Letters::used());
        $this->actingAs($this->admin);
        $this->assertFalse(LetterResource::canViewAny());
        $this->get(LetterResource::getUrl())->assertForbidden();
        Livewire::test(CreatePerson::class)->assertFormFieldDoesNotExist('postal_mail');
        $form = Livewire::test(CreateMailing::class)->assertFormFieldIsHidden('by_post')->assertFormFieldIsHidden('by_email');
        $form->assertDontSee('Zu drucken')->assertSee('0 Mails · 0 ausgeschlossen');
        Livewire::test(ListPeople::class)->assertTableBulkActionHidden('postal_mail')->assertTableBulkActionHidden('labels');
        $this->assertSame('Rechnungsvorlagen', DocumentTemplateResource::getPluralModelLabel());
        $this->assertStringNotContainsString('Briefe', CoreFields::purpose('address'));
        $this->assertSame(0, Person::query()->where('postal_mail', true)->count());

        Settings::set('use_letters', '1');
        $this->assertTrue(LetterResource::canViewAny());
        Livewire::test(CreatePerson::class)->assertFormFieldExists('postal_mail');
        Livewire::test(CreateMailing::class)->assertFormFieldIsVisible('by_post')->assertSee('0 Mails · 0 Briefe · 0 ausgeschlossen');
        $this->assertSame('Rechnungs- und Briefvorlagen', DocumentTemplateResource::getPluralModelLabel());
    }

    public function test_a_mailing_reaches_only_e_mail_addresses_and_names_the_others(): void
    {
        $people = [$this->person('Anna', 'anna@example.org', byPost: true), $this->person('Berta', byPost: true), $this->person('Carl')];
        $mailing = Mailing::query()->create(['name' => 'Info', 'mail_template_id' => MailTemplate::query()->where('key', 'newsletter')->value('id'), 'recipients' => ['person_ids' => array_map(fn (Person $p) => $p->id, $people)], 'routing' => 'person']);
        $plan = app(Mailings::class)->plan($mailing);
        $this->assertSame([['Anna', 'mail']], array_map(fn (array $m) => [$m['to']->first_name, $m['channel']], $plan['mails']), 'the mark "by post" counts for nothing');
        $this->assertSame([['Berta', 'no_email'], ['Carl', 'no_email']], array_map(fn (array $e) => [$e['person']->first_name, $e['reason']], $plan['excluded']));
        app(Mailings::class)->prepare($mailing);
        $this->assertSame(['mail'], $mailing->mails()->pluck('channel')->all());
    }

    public function test_an_invoice_that_reaches_nobody_is_named_and_its_reminder_is_not_counted_as_sent(): void
    {
        $berta = $this->invoice($this->person('Berta', byPost: true));
        $anna = $this->invoice($this->person('Anna', 'anna@example.org'));
        $this->assertTrue(app(Invoices::class)->send($anna));
        $this->assertFalse(app(Invoices::class)->send($berta));
        $this->actingAs($this->admin);
        Livewire::test(ListInvoices::class)->assertSee('nicht erreichbar: keine E-Mail-Adresse');
        $page = Livewire::test(ViewInvoice::class, ['record' => $berta->id])->assertSee('nicht erreichbar: keine E-Mail-Adresse');
        $page->callAction('resend')->assertNotified('Nicht gesendet, weil keine E-Mail-Adresse eingetragen ist: Berta Muster. Die Rechnung lässt sich als PDF ausdrucken.');
        Livewire::test(ViewInvoice::class, ['record' => $anna->id])->assertDontSee('nicht erreichbar');

        $this->travelTo(Carbon::parse('2027-04-20 10:00')); // both overdue
        $numbers = fn (): array => array_map(fn (array $r): ?string => $r['invoice']->number, app(Reminders::class)->pending());
        $this->assertSame([$anna->number], $numbers());
        $this->assertFalse(app(Reminders::class)->send($berta, 'overdue', 21));
        $this->assertSame(0, DB::table('invoice_reminders')->where('invoice_id', $berta->id)->count());
        $berta->payer?->contactPoints()->create(['type' => 'email', 'value' => 'berta@example.org']);
        $this->assertSame([$berta->number, $anna->number], $numbers(), 'reached as soon as there is an address');

        $firm = Organisation::query()->create(['name' => 'Firma', 'is_customer' => true]);
        $bill = app(Invoices::class)->issue(app(Invoices::class)->single($firm, [['description' => 'Raum', 'amount_cents' => 100]]));
        $this->assertFalse(app(Invoices::class)->send($bill), 'no letter to an organisation either');
        $this->assertSame(0, OutgoingMail::query()->where('channel', 'post')->count());
    }

    public function test_the_list_and_the_page_of_a_person_say_who_cannot_be_reached(): void
    {
        $this->actingAs($this->admin);
        $carl = $this->person('Carl', byPost: true);
        $anna = $this->person('Anna', 'anna@example.org');
        Livewire::test(ListPeople::class)->filterTable('post', 'unreachable')->assertCanSeeTableRecords([$carl])->assertCanNotSeeTableRecords([$anna]);
        Livewire::test(ViewPerson::class, ['record' => $carl->id])->assertSee('nicht erreichbar: keine E-Mail-Adresse');
        Livewire::test(ViewPerson::class, ['record' => $anna->id])->assertDontSee('nicht erreichbar')->assertDontSee('Briefe per Post');
    }

    public function test_switching_off_waits_for_the_letters_and_names_who_is_concerned(): void
    {
        Settings::set('use_letters', '1');
        $this->person('Anna', 'anna@example.org', byPost: true);
        $berta = $this->person('Berta', byPost: true);
        app(Invoices::class)->send($this->invoice($berta));
        $this->assertSame('Ein Brief wartet noch unter Zu drucken oder in einer vorbereiteten Aussendung. Bitte zuerst drucken oder die Aussendung abbrechen.', Letters::whyStays());
        $this->assertStringContainsString('2 Personen bekommen Briefe per Post, davon ohne E-Mail-Adresse: 1.', Letters::consequences());
        try {
            Letters::set(false, 'test');
            $this->fail('switched off although a letter waits');
        } catch (RuntimeException $e) {
            $this->assertTrue(Letters::used());
        }
        OutgoingMail::query()->where('channel', 'post')->update(['status' => 'printed']);
        $this->actingAs($this->admin);
        Livewire::test(GlobalSettingsPage::class)->assertSee('Briefe per Post verwenden');
        Letters::set(false, 'test');
        $this->assertFalse(Letters::used());
        $this->assertSame(2, Person::query()->where('postal_mail', true)->count(), 'the marks stay for later');
    }

    public function test_rest_refuses_what_letters_need_and_switches_them(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['people:read', 'people:write', 'mail:read', 'mail:write', 'settings:write', 'finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->getJson('/api/v1/letters')->assertConflict()->assertJsonPath('message', 'Briefe per Post sind ausgeschaltet (Globale Einstellungen: „Briefe per Post verwenden“).');
        $carl = $this->person('Carl');
        $this->withToken($token)->patchJson('/api/v1/people/'.$carl->public_id, ['postal_mail' => true])->assertUnprocessable()->assertJsonValidationErrors(['postal_mail']);
        $this->withToken($token)->patchJson('/api/v1/people/'.$carl->public_id, ['postal_mail' => false])->assertOk();
        $this->withToken($token)->postJson('/api/v1/people', ['first_name' => 'Dora', 'last_name' => 'Muster', 'birth_date' => '1960-01-01'])->assertCreated()->assertJsonPath('data.postal_mail', false);
        $template = MailTemplate::query()->where('key', 'newsletter')->value('id');
        $this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'X', 'template' => $template, 'by_post' => true])->assertUnprocessable()->assertJsonValidationErrors(['by_post']);
        $this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'X', 'template' => $template])->assertCreated()->assertJsonPath('data.by_post', false);

        $this->withToken($token)->patchJson('/api/v1/settings', ['use_letters' => true])->assertOk()->assertJsonPath('data.use_letters', '1');
        $this->withToken($token)->getJson('/api/v1/letters')->assertOk();
        $this->withToken($token)->patchJson('/api/v1/people/'.$carl->public_id, ['postal_mail' => true])->assertOk();
    }
}
