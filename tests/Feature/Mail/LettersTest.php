<?php

namespace Tests\Feature\Mail;

use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Letters\Pages\ListLetters;
use App\Filament\Resources\Letters\Widgets\PrintJobsWidget;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Group;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\PrintJob;
use App\Models\Role;
use App\Support\Audit\AuditCategories;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Reminders;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Mail\Labels;
use App\Support\Mail\Letters;
use App\Support\Mail\Mailings;
use App\Support\Mail\Routing;
use App\Support\Mail\Sender;
use App\Support\People\GroupMembers;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * V10: letters for people without e-mail – "by post" on the person, the print queue "To print" with one PDF for window
 * envelopes, the mail log, mailings and automations that put letters into the queue instead of doing nothing, and address
 * labels for a selection, a group or the letters.
 */
class LettersTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private Person $kim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        Settings::set('organisation_address', "Club house\nRiver road 2\n1234 Hilltown");
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        // Kim has no e-mail address and gets letters.
        $this->kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Krause', 'birth_date' => '1950-04-01', 'locale' => 'en',
            'street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'AT', 'postal_mail' => true]);
    }

    private function actAsAdmin(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
    }

    private function withMail(string $first, bool $post = false): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => '1980-01-01', 'locale' => 'en', 'postal_mail' => $post,
            'street' => 'Main street 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'DE']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($first).'@example.org', 'is_primary' => true]);

        return $person;
    }

    public function test_what_would_be_mailed_becomes_a_letter_of_the_print_queue_and_is_never_sent(): void
    {
        $letter = app(Composer::class)->queue('application_welcome', $this->kim);
        $this->assertNotNull($letter);
        $this->assertSame(['post', 'print', '', 'Kim Krause', $this->kim->id], [$letter->channel, $letter->status, $letter->to_address, $letter->to_name, $letter->person_id]);
        $this->assertStringNotContainsString('/login/link/', $letter->html.$letter->text, 'no personal link on paper');
        $this->assertStringNotContainsString('/mail/preferences/', $letter->html, 'no footer of a mail');

        // Without "by post" and without an address nothing is made, as before; with both, a letter instead of a mail.
        $nobody = Person::factory()->create(['first_name' => 'No', 'last_name' => 'Body', 'locale' => 'en']);
        $this->assertNull(app(Composer::class)->queue('application_welcome', $nobody));
        $both = $this->withMail('Bo', true);
        $this->assertSame('post', app(Composer::class)->queue('application_welcome', $both)?->channel);
        $this->assertSame('mail', app(Composer::class)->queue('application_welcome', $this->withMail('Em'))?->channel);
        // A newsletter is never a letter.
        $this->assertNull(app(Composer::class)->queue('application_welcome', $this->kim, kind: 'newsletter'));

        app(Sender::class)->process();
        $this->assertSame(2, Letters::waiting()->count(), 'the queue leaves letters alone');
        $this->assertSame(['sent'], OutgoingMail::query()->where('channel', 'mail')->pluck('status')->unique()->values()->all());
    }

    public function test_the_letters_pdf_has_the_address_in_the_window_and_the_invoice_behind_the_letter(): void
    {
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->kim, [['description' => 'Membership fee 2027', 'amount_cents' => 4500]]));
        $this->assertTrue(app(Invoices::class)->send($invoice));
        $letter = OutgoingMail::query()->sole();
        $this->assertEquals(['post', 'print', [['invoice_id' => $invoice->id, 'paid' => false]]], [$letter->channel, $letter->status, $letter->attachments]);
        $this->assertSame(['name' => 'Kim Krause', 'lines' => ['Garden lane 4', '1234 Hilltown']], Letters::address($letter), 'the home country is not printed');

        $html = view('pdf.letters', ['letters' => [['mail' => $letter, 'address' => Letters::address($letter), 'body' => Letters::printable($letter->html), 'invoices' => [['invoice' => $invoice->load('lines'), 'paid' => false]], 'enclosures' => ['Invoice-R1.pdf']]],
            'org' => InvoicePdf::organisation(), 'locale' => 'en', 'pdf' => app(InvoicePdf::class)])->render();
        foreach (['Kim Krause', 'Garden lane 4', '1234 Hilltown', 'Club house, River road 2, 1234 Hilltown', 'Enclosures:', 'Membership fee 2027', $letter->subject] as $text) {
            $this->assertStringContainsString(e($text), $html);
        }
        $pdf = app(Letters::class)->pdf(collect([$letter]));
        $this->assertStringStartsWith('%PDF', $pdf);
        if (getenv('KASMIN_DUMP_PDF')) {
            file_put_contents(storage_path('app/letters-test.pdf'), $pdf);
        }

        // A person abroad gets the country in capitals in the last line; without an address the letter stays in the queue.
        $abroad = $this->withMail('Lou', true);
        $this->assertSame(['Main street 1', '1010 Vienna', 'GERMANY'], Letters::ofPerson($abroad)['lines'] ?? null);
        $this->kim->forceFill(['street' => null])->save();
        $this->assertNull(Letters::address($letter->refresh()));
        $this->expectException(RuntimeException::class);
        app(Letters::class)->pdf(collect([$letter]));
    }

    public function test_links_are_written_out_on_paper(): void
    {
        $this->assertSame('See <b>the portal</b> (https://example.org/portal) or https://example.org/x.',
            Letters::printable('See <a href="https://example.org/portal"><b>the portal</b></a> or <a href="https://example.org/x">https://example.org/x</a>.<img src="https://tracker.example/p.png"><script>x()</script><link rel="stylesheet" href="/etc/x.css"><iframe src="file:///etc/passwd"></iframe>'));
        $this->assertSame('<p style="background: none">x</p>', Letters::printable('<p style="background: url(file:///etc/passwd)">x</p>'));
    }

    public function test_organisations_without_e_mail_or_by_post_get_their_invoices_as_letters(): void
    {
        $town = app(Organisations::class)->create(['name' => 'Municipality of Hilltown', 'is_customer' => true, 'contact_person' => 'Robin Clerk', 'address' => "Town hall\n1234 Hilltown"]);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($town, [['description' => 'Performance', 'amount_cents' => 120000]]));
        $this->assertTrue(app(Invoices::class)->send($invoice));
        $letter = OutgoingMail::query()->sole();
        $this->assertSame(['post', $town->id, 'Municipality of Hilltown'], [$letter->channel, $letter->organisation_id, $letter->to_name]);
        $this->assertSame(['name' => 'Municipality of Hilltown', 'lines' => ['Attn. Robin Clerk', 'Town hall', '1234 Hilltown']], Letters::address($letter));
        $this->assertStringContainsString('Hello Robin Clerk,', $letter->text);

        app(Organisations::class)->update($town, ['email' => 'office@hilltown.example', 'postal_mail' => true]);
        $this->travelTo($invoice->due_on?->copy()->addDays(8)->setTime(9, 0) ?? now());
        $pending = app(Reminders::class)->pending();
        $this->assertTrue(app(Reminders::class)->send($invoice, $pending[0]['kind'], $pending[0]['days']));
        $this->assertSame(2, Letters::waiting()->where('organisation_id', $town->id)->count(), 'the reminder too, as it is by post');
    }

    public function test_mailings_and_automations_put_letters_into_the_queue_instead_of_leaving_people_out(): void
    {
        $group = Group::query()->create(['name' => 'General meeting', 'kind' => 'manual']);
        $email = $this->withMail('Em');
        $none = Person::factory()->create(['first_name' => 'Noel', 'last_name' => 'None', 'locale' => 'en']);
        foreach ([$this->kim, $email, $none] as $person) {
            GroupMembers::join($group, $person->id, 'admin', trigger: false);
        }
        $mailing = Mailing::query()->create(['name' => 'Invitation', 'mail_template_id' => MailTemplate::query()->where('key', 'newsletter')->value('id'),
            'recipients' => ['group_ids' => [$group->id]], 'routing' => 'person']);
        $plan = app(Mailings::class)->plan($mailing);
        $this->assertEqualsCanonicalizing([$this->kim->id, $email->id], array_map(fn (array $m) => $m['to']->id, $plan['mails']));
        $this->assertSame([['Noel', 'no_email']], array_map(fn (array $e) => [$e['person']->first_name, $e['reason']], $plan['excluded']));
        $this->assertSame(2, app(Mailings::class)->prepare($mailing));
        $this->assertSame(['mail' => 'held', 'post' => 'held'], OutgoingMail::query()->pluck('status', 'channel')->all());
        app(Mailings::class)->send($mailing);
        $this->assertSame(['mail' => 'queued', 'post' => 'print'], OutgoingMail::query()->pluck('status', 'channel')->all());
        // F3 (0.36): a mailing cancelled after sending takes its letters out of "To print" too.
        app(Mailings::class)->cancel($mailing);
        $this->assertSame(['mail' => 'cancelled', 'post' => 'cancelled'], OutgoingMail::query()->pluck('status', 'channel')->all());
        $this->assertSame(0, Letters::waiting()->count());

        // Who gets a mail about a person: an adult by post gets it itself instead of nobody; a child's go to its legal guardians.
        $this->assertSame([$this->kim->id], array_map(fn (Person $p) => $p->id, Routing::recipients('event_information', $this->kim)));
        $child = Person::factory()->create(['first_name' => 'Cy', 'last_name' => 'Krause', 'birth_date' => '2016-01-01', 'locale' => 'en', 'postal_mail' => true]);
        app(Guardianships::class)->add($child, $email, 'admin');
        $this->assertSame([$email->id], array_map(fn (Person $p) => $p->id, Routing::recipients('event_information', $child)));
        // F4 (0.36): the same in a mailing "to the person and its legal guardians" – no extra letter to the child.
        $both = Mailing::query()->create(['name' => 'Camp news', 'mail_template_id' => MailTemplate::query()->where('key', 'newsletter')->value('id'),
            'recipients' => ['person_ids' => [$child->id]], 'routing' => 'both']);
        $this->assertSame([$email->id], array_map(fn (array $m) => $m['to']->id, app(Mailings::class)->plan($both)['mails']));
    }

    public function test_letters_are_marked_printed_and_put_back_with_an_entry_in_the_audit_log(): void
    {
        $ids = [(int) app(Composer::class)->queue('application_welcome', $this->kim)?->id, (int) app(Composer::class)->queue('application_welcome', $this->kim)?->id];
        $this->assertSame(2, app(Letters::class)->markPrinted($ids, $this->admin));
        $this->assertSame(0, app(Letters::class)->markPrinted($ids, $this->admin), 'once');
        $printed = OutgoingMail::query()->findOrFail($ids[0]);
        $this->assertSame(['printed', $this->admin->id], [$printed->status, $printed->printed_by_id]);
        $this->assertNotNull($printed->sent_at);
        $this->assertSame(1, app(Letters::class)->unmark([$ids[0]]));
        $this->assertSame(1, Letters::waiting()->count());
        $this->assertSame('mail', AuditCategories::of('letters.printed'));
        $this->assertSame(['letters.printed', 'letters.unmarked'], AuditEvent::query()->where('action', 'like', 'letters.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_the_page_to_print_downloads_the_letters_and_only_editors_mark_them(): void
    {
        app(Composer::class)->queue('application_welcome', $this->kim);
        $this->actAsAdmin();
        $this->get('/admin/letters')->assertOk()->assertSee('Kim Krause')->assertSee('Garden lane 4, 1234 Hilltown')->assertSee('Print all');
        $this->get('/admin/outgoing-mails')->assertOk()->assertSee('by post');
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => true])->assertFileDownloaded();
        $this->assertSame(0, Letters::waiting()->count());
        $this->assertSame('printed', OutgoingMail::query()->where('channel', 'post')->sole()->status);
        // The messages of marking and putting back count (review after 0.46.0: they showed the whole plural rule with "|").
        $letters = OutgoingMail::query()->where('channel', 'post')->get();
        Livewire::test(ListLetters::class)->filterTable('status', 'printed')->callTableBulkAction('back', $letters)->assertNotified('1 letter put back');
        Livewire::test(ListLetters::class)->callTableBulkAction('printed', $letters)->assertNotified('1 letter marked as printed');

        // Who may only see the mail log downloads, but marks nothing.
        $letter = app(Composer::class)->queue('application_welcome', $this->kim);
        $role = Role::query()->create(['key' => 'reader', 'name' => ['en' => 'Reader'], 'is_admin' => true, 'permissions' => ['mailings' => 'view']]);
        $reader = Person::factory()->create(['locale' => 'en']);
        $reader->roleAssignments()->create(['role_id' => $role->id]);
        $this->actingAs(self::loginAddress($reader->id, 'reader@example.org'))->withSession(['two_factor_passed' => true]);
        Livewire::test(ListLetters::class)->assertTableBulkActionHidden('printed')->callTableBulkAction('print', [$letter], ['mark' => true])->assertFileDownloaded();
        $this->assertSame('print', $letter?->refresh()->status);
    }

    public function test_the_treasurer_prints_the_invoices_by_post_and_others_do_not_see_the_letters(): void
    {
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->kim, [['description' => 'Membership fee 2027', 'amount_cents' => 4500]]));
        $this->assertTrue(app(Invoices::class)->send($invoice));
        $letter = OutgoingMail::query()->where('channel', 'post')->sole();
        $treasurer = Person::factory()->create(['locale' => 'en']);
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $leader = Person::factory()->create(['locale' => 'en']);
        $leader->roleAssignments()->create(['role_id' => Role::query()->where('key', 'camp_leader')->value('id')]);
        $leader = self::loginAddress($leader->id, 'leader@example.org');
        $this->actingAs(self::loginAddress($treasurer->id, 'treasurer@example.org'))->withSession(['two_factor_passed' => true]);
        $this->get('/admin/letters')->assertOk()->assertSee('Kim Krause');
        Livewire::test(ListLetters::class)->assertTableBulkActionVisible('printed')->callTableBulkAction('printed', [$letter]);
        $this->assertSame('printed', $letter->refresh()->status);

        $this->actingAs($leader)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/letters')->assertForbidden();

        $finance = ApiToken::issue($this->admin, 'finance', ['finance:read', 'finance:write'])['plain'];
        $people = ApiToken::issue($this->admin, 'people', ['people:read'])['plain'];
        $this->withToken($finance)->postJson('/api/v1/letters/printed', ['ids' => [$letter->id], 'printed' => false])->assertOk()->assertJsonPath('data.changed', 1);
        $this->withToken($people)->getJson('/api/v1/letters')->assertForbidden();
        $this->withToken($people)->get('/api/v1/labels?letters=1')->assertForbidden();
    }

    /**
     * F2 (0.36): who has only the finance – the treasurer, the auditor who only reads the accounting – sees the letters about
     * invoices, not the mailings, invitations and mails of automations with their texts and addresses.
     */
    public function test_the_finance_alone_sees_only_the_letters_about_invoices(): void
    {
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->kim, [['description' => 'Membership fee 2027', 'amount_cents' => 4500]]));
        app(Invoices::class)->send($invoice);
        $bill = OutgoingMail::query()->where('channel', 'post')->sole();
        $private = app(Composer::class)->queue('application_welcome', Person::factory()->create(['first_name' => 'Pia', 'last_name' => 'Private', 'locale' => 'en',
            'street' => 'Secret way 7', 'postal_code' => '1234', 'city' => 'Hilltown', 'postal_mail' => true]));
        $this->assertNotNull($private);
        $readers = [];
        foreach (['treasurer', 'auditor'] as $key) {
            $person = Person::factory()->create(['locale' => 'en']);
            $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $key)->value('id')]);
            $readers[] = self::loginAddress($person->id, $key.'@example.org');
        }
        foreach ($readers as $reader) {
            $this->actingAs($reader)->withSession(['two_factor_passed' => true]);
            $this->get('/admin/letters')->assertOk()->assertSee('Kim Krause')->assertDontSee('Pia Private')->assertDontSee('Secret way 7');
            Livewire::test(ListLetters::class)->assertCanSeeTableRecords([$bill])->assertCanNotSeeTableRecords([$private]);
        }
        $this->actAsAdmin();
        Livewire::test(ListLetters::class)->assertCanSeeTableRecords([$bill, $private]);

        $finance = ApiToken::issue($this->admin, 'finance', ['finance:read', 'finance:write', 'people:read'])['plain'];
        $this->assertSame([$bill->id], array_column((array) $this->withToken($finance)->getJson('/api/v1/letters')->assertOk()->json('data'), 'id'));
        $this->withToken($finance)->get('/api/v1/letters/pdf?ids='.$private->id)->assertUnprocessable();
        $this->withToken($finance)->postJson('/api/v1/letters/printed', ['ids' => [$private->id]])->assertOk()->assertJsonPath('data.changed', 0);
        $mail = ApiToken::issue($this->admin, 'mail', ['mail:read'])['plain'];
        $this->assertEqualsCanonicalizing([$bill->id, $private->id], array_column((array) $this->withToken($mail)->getJson('/api/v1/letters')->assertOk()->json('data'), 'id'));
    }

    protected function tearDown(): void
    {
        Letters::$perPdf = 40;
        Labels::$perPdf = 200;
        parent::tearDown();
    }

    /** F10 (0.36): at most $perPdf letters or labels in one PDF; more are printed in parts – on the page and via REST. */
    public function test_more_letters_than_fit_in_one_pdf_are_printed_in_parts(): void
    {
        // 200 letters with invoices took 70 s and 140 MB in DomPDF (0.39.1): 40 letters per PDF; labels are light, 200.
        $this->assertSame([40, 200], [Letters::$perPdf, Labels::$perPdf]);
        $this->assertSame([1 => '1–40', 2 => '41–80', 3 => '81–90'], Letters::parts(90));
        $this->assertSame([1 => '1–200', 2 => '201–400', 3 => '401–450'], Letters::parts(450, Labels::$perPdf));
        Letters::$perPdf = 2;
        Labels::$perPdf = 2;
        $ids = [];
        foreach (range(1, 3) as $i) {
            $ids[] = (int) app(Composer::class)->queue('application_welcome', $this->kim)?->id;
        }
        $this->assertSame([1 => '1–2', 2 => '3–3'], Letters::parts(3));
        try {
            app(Letters::class)->pdf(Letters::waiting()->get());
            $this->fail('three letters do not fit');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('At most 2', $e->getMessage());
        }
        try {
            app(Labels::class)->pdf(Labels::ofLetters(Letters::waiting()->get())['addresses']);
            $this->fail('three labels do not fit');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('At most 2', $e->getMessage());
        }

        $token = ApiToken::issue($this->admin, 'script', ['people:read', 'mail:read'])['plain'];
        $pdf = $this->withToken($token)->get('/api/v1/letters/pdf')->assertOk();
        $this->assertSame(['3', '2'], [$pdf->headers->get('X-Letters-Total'), $pdf->headers->get('X-Letters-Parts')]);
        $this->withToken($token)->get('/api/v1/letters/pdf?part=2')->assertOk();
        $labels = $this->withToken($token)->get('/api/v1/labels?letters=1&part=2')->assertOk();
        $this->assertSame(['3', '2'], [$labels->headers->get('X-Labels-Total'), $labels->headers->get('X-Labels-Parts')]);

        Storage::fake('local');
        // The page (0.46): more than fit in one PDF are made in the background in blocks and joined into one file – these
        // three in the click (one block, the rest by the page or the cron job, see LettersInBackgroundTest).
        $this->actAsAdmin();
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => true])->assertNotified();
        $this->assertSame(3, Letters::waiting()->count(), 'nothing is marked before the download');
        Artisan::call('kasmin:continue');
        $job = PrintJob::query()->sole();
        $this->assertSame(['done', 2], [$job->status, $job->blocks]);
        $this->get(route('admin.print-jobs.download', $job))->assertOk()->assertDownload();
        $this->assertSame(3, Letters::waiting()->count(), 'the download marks nothing (0.46.1)');
        Livewire::test(PrintJobsWidget::class)->call('markPrinted', $job->id)->assertNotified('3 letters marked as printed');
        $this->assertSame(0, Letters::waiting()->count(), 'all three are printed, in one file');
    }

    public function test_address_labels_for_a_selection_a_group_and_from_a_start_label(): void
    {
        $people = [$this->kim, $this->withMail('Lou'), Person::factory()->create(['first_name' => 'No', 'last_name' => 'Address', 'locale' => 'en'])];
        $found = Labels::ofPeople($people);
        $this->assertSame([2, 1], [count($found['addresses']), $found['missing']]);
        $html = view('pdf.labels', ['pages' => array_chunk([null, null, ...$found['addresses']], 24), 'sheet' => Labels::LAYOUTS['3x8'], 'left' => 0])->render();
        // Start at label 3: the first address is the third label of the first row, the second one the first of the second row.
        $this->assertStringContainsString('left: 140mm; top: 0.5mm;', $html);
        $this->assertStringContainsString('left: 0mm; top: 37.5mm;', $html);
        $pdf = app(Labels::class)->pdf($found['addresses'], '3x8', 3, 'test');
        $this->assertStringStartsWith('%PDF', $pdf);
        if (getenv('KASMIN_DUMP_PDF')) {
            file_put_contents(storage_path('app/labels-test.pdf'), $pdf);
        }
        $this->assertSame('3 × 8 (70 × 37 mm, 24 per sheet)', Labels::options()['3x8']);
        $this->expectException(RuntimeException::class);
        app(Labels::class)->pdf([], '3x8');
    }

    /**
     * Review 0.36, B3: "Merge address labels – one per address": people at the same address share one label with both names, a
     * child's label goes to its legal guardian (once, also when the legal guardian is chosen too); without the option one per
     * person. The list of people, a group, REST and MCP offer it.
     */
    public function test_labels_can_be_merged_to_one_per_address(): void
    {
        $alex = $this->withMail('Alex');
        $sam = $this->withMail('Sam'); // Main street 1, 1010 Vienna as well
        $child = Person::factory()->create(['first_name' => 'Cleo', 'last_name' => 'Ash', 'birth_date' => now()->subYears(8)->toDateString(), 'locale' => 'en']);
        app(Guardianships::class)->add($child, $alex, 'test');
        $people = [$this->kim, $alex, $child, $sam];

        $this->assertSame(4, count(Labels::forPeople($people, false)['addresses']) + Labels::forPeople($people, false)['missing']);
        $merged = Labels::perAddress($people);
        $this->assertSame([['name' => 'Kim Krause', 'lines' => ['Garden lane 4', '1234 Hilltown']], ['name' => 'Alex Ash and Sam Ash', 'lines' => ['Main street 1', '1010 Vienna', 'GERMANY']]],
            $merged['addresses']);
        $this->assertSame(0, $merged['missing']);
        $this->assertSame(['Alex Ash'], array_column(Labels::perAddress([$child])['addresses'], 'name'), 'to the legal guardian');

        $this->actAsAdmin();
        Livewire::test(ListPeople::class)->callTableBulkAction('labels', [$alex, $sam], ['layout' => '3x8', 'start' => 1, 'merge' => true])->assertFileDownloaded();
        $this->assertSame(1, AuditEvent::query()->where('action', 'labels.printed')->latest('id')->firstOrFail()->meta['count'] ?? null);

        $token = ApiToken::issue($this->admin, 'script', ['people:read'])['plain'];
        $ids = implode(',', [$alex->public_id, $sam->public_id, $child->public_id]);
        $this->withToken($token)->get('/api/v1/labels?people='.$ids.'&merge=1')->assertOk();
        $this->assertSame(1, AuditEvent::query()->where('action', 'labels.printed')->latest('id')->firstOrFail()->meta['count'] ?? null);
        $this->withToken($token)->get('/api/v1/labels?people='.$ids)->assertOk();
        $this->assertSame(2, AuditEvent::query()->where('action', 'labels.printed')->latest('id')->firstOrFail()->meta['count'] ?? null, 'one per person; Cleo has no address of its own');
    }

    public function test_labels_and_by_post_in_the_list_of_people_and_on_a_group(): void
    {
        $this->actAsAdmin();
        $lou = $this->withMail('Lou');
        Livewire::test(ListPeople::class)->callTableBulkAction('labels', [$this->kim, $lou], ['layout' => '3x8', 'start' => 1])->assertFileDownloaded();
        Livewire::test(ListPeople::class)->callTableBulkAction('postal_mail', [$lou], ['postal_mail' => true]);
        $this->assertTrue($lou->refresh()->postal_mail);
        Livewire::test(ListPeople::class)->filterTable('post', 'post')->assertCanSeeTableRecords([$this->kim, $lou])->assertCanNotSeeTableRecords([$this->admin]);
        $none = Person::factory()->create(['first_name' => 'Noel', 'last_name' => 'None', 'locale' => 'en']);
        Livewire::test(ListPeople::class)->filterTable('post', 'unreachable')->assertCanSeeTableRecords([$none])->assertCanNotSeeTableRecords([$this->kim, $lou]);
        $this->get('/admin/people/'.$none->id)->assertOk()->assertSee('no e-mail address – by post?');

        $group = Group::query()->create(['name' => 'Board', 'kind' => 'manual']);
        GroupMembers::join($group, $this->kim->id, 'admin', trigger: false);
        Livewire::test(EditGroup::class, ['record' => $group->getRouteKey()])->callAction('labels', ['layout' => '2x7', 'start' => 1])->assertFileDownloaded();
        $this->assertSame(2, AuditEvent::query()->where('action', 'labels.printed')->count());
    }

    public function test_a_new_person_without_e_mail_is_suggested_by_post(): void
    {
        $this->actAsAdmin();
        Livewire::test(CreatePerson::class)->assertSchemaStateSet(['postal_mail' => true])
            ->fillForm(['first_name' => 'Pat', 'last_name' => 'Post'])->call('create')->assertHasNoFormErrors();
        $this->assertTrue(Person::query()->where('first_name', 'Pat')->sole()->postal_mail);

        // The import: as the column says, else suggested for a new person without e-mail address and legal guardians.
        $importer = app(PeopleImporter::class);
        $importer->import([
            ['first_name' => 'Ina', 'last_name' => 'Import'],
            ['first_name' => 'Emma', 'last_name' => 'Import', 'email' => 'emma@example.org'],
            ['first_name' => 'Oli', 'last_name' => 'Import', 'postal_mail' => 'no'],
            ['first_name' => 'Ulli', 'last_name' => 'Import', 'email' => 'ulli@example.org', 'postal_mail' => 'ja'],
            ['first_name' => 'Cleo', 'last_name' => 'Import', 'birth_date' => '2017-05-01', 'guardian1_first_name' => 'Gil', 'guardian1_last_name' => 'Import', 'guardian1_email' => 'gil@example.org'],
        ], 'file');
        $this->assertSame(['Cleo' => false, 'Emma' => false, 'Gil' => false, 'Ina' => true, 'Oli' => false, 'Ulli' => true],
            Person::query()->where('last_name', 'Import')->orderBy('first_name')->pluck('postal_mail', 'first_name')->map(fn ($v) => (bool) $v)->all());
    }

    public function test_rest_and_mcp_for_by_post_the_print_queue_and_labels(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['people:read', 'people:write', 'mail:read', 'mail:write'])['plain'];
        $reader = ApiToken::issue($this->admin, 'reader', ['mail:read'])['plain'];
        $created = $this->withToken($token)->postJson('/api/v1/people', ['first_name' => 'Rey', 'last_name' => 'Rest', 'street' => 'Elm road 1', 'postal_code' => '1234', 'city' => 'Hilltown'])
            ->assertCreated()->json('data');
        $this->assertTrue($created['postal_mail'], 'without e-mail suggested');
        $this->withToken($token)->patchJson('/api/v1/people/'.$created['id'], ['postal_mail' => false])->assertOk()->assertJsonPath('data.postal_mail', false);
        $this->withToken($token)->patchJson('/api/v1/people/'.$this->kim->public_id, ['postal_mail' => true])->assertOk();

        $letter = app(Composer::class)->queue('application_welcome', $this->kim);
        $list = $this->withToken($reader)->getJson('/api/v1/letters')->assertOk();
        $this->assertSame([[$letter?->id, ['Kim Krause', 'Garden lane 4', '1234 Hilltown']]], array_map(fn (array $l) => [$l['id'], $l['address']], (array) $list->json('data')));
        $this->assertSame(1, $list->json('meta.waiting'));
        $this->assertStringStartsWith('%PDF', (string) $this->withToken($reader)->get('/api/v1/letters/pdf')->assertOk()->getContent());
        $this->withToken($reader)->postJson('/api/v1/letters/printed', ['ids' => [$letter?->id]])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/letters/printed', ['ids' => [$letter?->id]])->assertOk()->assertJsonPath('data.changed', 1)->assertJsonPath('data.waiting', 0);
        $this->withToken($token)->get('/api/v1/letters/pdf')->assertUnprocessable();

        $this->withToken($reader)->get('/api/v1/labels?people='.$this->kim->public_id)->assertForbidden();
        $labels = $this->withToken($token)->get('/api/v1/labels?people='.$this->kim->public_id.','.$this->admin->public_id.'&layout=2x8&start=2')->assertOk();
        $this->assertSame(['application/pdf', '1'], [$labels->headers->get('Content-Type'), $labels->headers->get('X-Labels-Missing')]);
        $this->withToken($token)->get('/api/v1/labels')->assertUnprocessable();
        $this->withToken($token)->get('/api/v1/labels?people='.$this->admin->public_id)->assertUnprocessable();

        // MCP lists and marks; the PDFs are files and stay with REST.
        $mcp = ApiToken::issue($this->admin, 'assistant', ['mail:read', 'mail:write'], true)['plain'];
        $call = fn (string $name, array $arguments) => (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text'), true);
        $this->assertSame([$letter?->id], array_column($call('list_letters', ['status' => 'printed'])['data'] ?? [], 'id'));
        $this->assertSame(1, $call('mark_letters_printed', ['ids' => [$letter?->id], 'printed' => false])['data']['changed'] ?? null);
        $this->assertSame('print', $letter?->refresh()->status);
    }
}
