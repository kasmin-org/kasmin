<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\BankImport;
use App\Models\Event;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Finance\BankStatement;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use App\Support\Mail\Mailings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** What an assistant could not do before – a new mail template, a draft changed or deleted, a bank statement, a reduced place. */
class AssistantToolsTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        Storage::fake('local');
        app(Defaults::class)->install('en');
        Settings::set('ai_processing', 'all');
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
    }

    private function token(string ...$scopes): string
    {
        return ApiToken::issue($this->admin, 'Assistant', array_values($scopes), true)['plain'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function tool(string $token, string $name, array $arguments = []): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
    }

    /**
     * @param  TestResponse<JsonResponse>  $answer
     * @return array<array-key, mixed>
     */
    private function data(TestResponse $answer): array
    {
        $text = $answer->json('result.content.0.text');
        $this->assertIsString($text);
        $this->assertFalse($answer->json('result.isError'), $text);
        $json = json_decode($text, true);

        return is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /** @param  TestResponse<JsonResponse>  $answer */
    private function id(TestResponse $answer): int
    {
        $id = $answer->assertCreated()->json('data.id');
        $this->assertIsInt($id);

        return $id;
    }

    /**
     * @param  TestResponse<JsonResponse>  $answer
     * @return list<string>
     */
    private function files(TestResponse $answer): array
    {
        return array_values(array_filter((array) ($this->data($answer)['files'] ?? null), is_string(...)));
    }

    private function template(string $name = 'Packing list', string $group = 'general'): MailTemplate
    {
        return MailTemplate::query()->create(['name' => $name, 'group' => $group, 'subject' => 'Hello', 'html' => '<p>{{ recipient.full_name }}</p>']);
    }

    public function test_a_new_mail_template_is_checked_against_the_placeholders_of_its_group(): void
    {
        $token = $this->token('mail:read', 'mail:write');
        $made = $this->data($this->tool($token, 'create_mail_template', ['name' => 'Spring letter', 'subject' => 'Spring at {{ organisation.name }}', 'html' => '<p>{{ recipient.full_name }}</p>']));
        $this->assertSame(['Spring letter', 'general', 'guardians', 1], [$made['name'], $made['group'], $made['audience'], $made['version']]);
        $this->assertTrue(MailTemplate::forMailings(false)->whereKey($made['id'])->exists(), 'can be chosen for a mailing');

        $wrong = ['name' => 'Wrong', 'subject' => 'Invoice {{ invoice.number }}', 'html' => '<p>x</p>'];
        $this->withToken($token)->postJson('/api/v1/mail-templates', $wrong)->assertUnprocessable()->assertJsonValidationErrors('html');
        $this->withToken($token)->postJson('/api/v1/mail-templates', ['group' => 'invoice'] + $wrong)->assertCreated()->assertJsonPath('data.group', 'invoice');
        // The plain text part is always made from the HTML: a "text" sent is refused as no longer supported.
        $this->withToken($token)->postJson('/api/v1/mail-templates', ['name' => 'Plain', 'subject' => 'Hello', 'html' => '<p>Hi</p>', 'text' => '{{ invoice.number }}'])
            ->assertUnprocessable()->assertJsonValidationErrors(['text' => 'made from html']);
        $this->withToken($token)->postJson('/api/v1/mail-templates', ['name' => 'Plain', 'subject' => 'Hello', 'html' => '<p>Hi</p>'])->assertCreated()->assertJsonMissingPath('data.text');
        $this->withToken($token)->postJson('/api/v1/mail-templates', ['name' => 'spring LETTER'] + $wrong)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->withToken($this->token('mail:read'))->postJson('/api/v1/mail-templates', $wrong)->assertForbidden();
    }

    public function test_a_draft_is_changed_and_what_is_left_out_stays(): void
    {
        $token = $this->token('mail:read', 'mail:write');
        $kim = Person::factory()->create(['birth_date' => '1990-01-01']);
        $kim->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        $group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        $event = Event::query()->create(['title' => 'Concert', 'status' => 'open', 'starts_at' => '2027-05-01 18:00', 'ends_at' => '2027-05-01 22:00']);
        $id = $this->id($this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'News', 'template' => $this->template()->id, 'people' => [$kim->public_id], 'scheduled_at' => '2027-03-05T08:00']));
        $this->withToken($token)->postJson("/api/v1/mailings/{$id}/prepare")->assertOk()->assertJsonPath('data.status', 'prepared')->assertJsonPath('data.mails_count', 1);

        // As MySQL gives a JSON column back: with its keys in another order. That is no change either.
        DB::table('mailings')->where('id', $id)->update(['recipients' => json_encode(array_reverse(Mailing::query()->findOrFail($id)->recipients, true))]);
        $this->assertSame('prepared', $this->data($this->tool($token, 'update_mailing', ['id' => $id, 'name' => 'News in March']))['status'], 'another name changes no mail');
        $changed = $this->data($this->tool($token, 'update_mailing', ['id' => $id, 'groups' => [$group->id], 'event' => $event->public_id, 'statuses' => ['confirmed']]));
        $this->assertSame(['News in March', 'draft', 0], [$changed['name'], $changed['status'], $changed['mails_count']], 'prepared mails of the old version are gone');
        $mailing = Mailing::query()->findOrFail($id);
        $this->assertEquals(['group_ids' => [$group->id], 'event_id' => $event->id, 'statuses' => ['confirmed'], 'person_ids' => [$kim->id]], $mailing->recipients);
        $this->assertSame('2027-03-05 08:00', $mailing->scheduled_at?->setTimezone(LocalTime::timezone())->format('Y-m-d H:i'));

        $this->tool($token, 'update_mailing', ['id' => $id, 'clear' => ['event', 'people', 'scheduled_at', 'statuses']]);
        $mailing->refresh();
        $this->assertEquals(['group_ids' => [$group->id], 'event_id' => null, 'statuses' => [], 'person_ids' => []], $mailing->recipients);
        $this->assertNull($mailing->scheduled_at);
    }

    public function test_only_templates_a_mailing_can_fill_are_taken(): void
    {
        $token = $this->token('mail:read', 'mail:write');
        $event = Event::query()->create(['title' => 'Concert', 'status' => 'open', 'starts_at' => '2027-05-01 18:00', 'ends_at' => '2027-05-01 22:00']);
        $invoice = $this->template('My invoice', 'invoice');
        $about = $this->template('Before the concert', 'event');
        $this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'X', 'template' => $invoice->id])->assertUnprocessable()->assertJsonValidationErrors('template');
        $this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'X', 'template' => $about->id])->assertUnprocessable()->assertJsonValidationErrors('template');
        $id = $this->id($this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'X', 'template' => $about->id, 'event' => $event->public_id]));
        $this->withToken($token)->patchJson("/api/v1/mailings/{$id}", ['event' => null])->assertUnprocessable()->assertJsonValidationErrors('template');
    }

    public function test_files_are_attached_and_taken_off_again(): void
    {
        $token = $this->token('mail:read', 'mail:write');
        $id = $this->id($this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'News', 'template' => $this->template()->id]));
        $pdf = "%PDF-1.4\n1 0 obj\n<< >>\nendobj\ntrailer\n<< >>\n%%EOF";
        [$file] = $this->files($this->tool($token, 'add_mailing_file', ['id' => $id, 'file_name' => '../Packing list.PDF', 'content' => base64_encode($pdf)]));
        $this->assertMatchesRegularExpression('/^[a-z0-9]{6}-packing-list\.pdf$/', $file);
        Storage::disk('local')->assertExists('mail-attachments/'.$file);
        $this->withToken($token)->post("/api/v1/mailings/{$id}/files", ['file' => UploadedFile::fake()->image('poster.png')], ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(2, 'data.files');
        // What it is, is decided by the content, not by the name.
        $this->withToken($token)->postJson("/api/v1/mailings/{$id}/files", ['file_name' => 'x.pdf', 'content' => base64_encode('<?php echo 1;')])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->withToken($token)->postJson("/api/v1/mailings/{$id}/files", ['file_name' => 'x.pdf', 'content' => 'not base64 *'])->assertUnprocessable();

        $this->assertCount(1, $this->files($this->tool($token, 'remove_mailing_file', ['id' => $id, 'file' => $file])));
        $this->withToken($token)->deleteJson("/api/v1/mailings/{$id}/files/{$file}")->assertNotFound();
        foreach (range(1, 4) as $n) {
            $this->withToken($token)->postJson("/api/v1/mailings/{$id}/files", ['file_name' => "{$n}.pdf", 'content' => base64_encode($pdf)])->assertCreated();
        }
        $this->withToken($token)->postJson("/api/v1/mailings/{$id}/files", ['file_name' => '6.pdf', 'content' => base64_encode($pdf)])->assertUnprocessable();
    }

    public function test_only_a_mailing_that_was_not_sent_is_changed_or_deleted(): void
    {
        $token = $this->token('mail:read', 'mail:write');
        $kim = Person::factory()->create(['birth_date' => '1990-01-01']);
        $kim->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        $id = $this->id($this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'News', 'template' => $this->template()->id, 'people' => [$kim->public_id]]));
        $this->withToken($token)->postJson("/api/v1/mailings/{$id}/prepare")->assertOk();
        Mailing::query()->whereKey($id)->update(['status' => 'sending']);
        $this->withToken($token)->patchJson("/api/v1/mailings/{$id}", ['name' => 'Other'])->assertUnprocessable();
        $this->withToken($token)->deleteJson("/api/v1/mailings/{$id}")->assertUnprocessable();
        Mailing::query()->whereKey($id)->update(['status' => 'prepared']);
        $this->tool($token, 'delete_mailing', ['id' => $id])->assertJsonPath('result.isError', false);
        $this->assertSame([0, 0], [Mailing::query()->count(), OutgoingMail::query()->count()], 'with its prepared mails');
    }

    public function test_a_bank_statement_is_taken_in_like_in_the_interface(): void
    {
        $token = $this->token('finance:read', 'finance:write');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Krause', 'birth_date' => '1990-01-01']);
        $kim->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($kim, [['description' => 'Course', 'amount_cents' => 5000]]));
        $csv = "Amount,Day,Text\n50.00,2027-03-01,{$invoice->reference}\n12.00,2027-03-01,Somebody\n";
        $layout = ['content' => $csv, 'columns' => ['amount' => 1, 'date' => 2, 'reference' => 3], 'delimiter' => ',', 'date_format' => 'Y-m-d', 'skip_rows' => 1];
        $done = $this->data($this->tool($token, 'import_bank_statement', $layout));
        $this->assertSame([2, 1, 0], [$done['imported'], $done['matched'], $done['remaining']]);
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame('held', OutgoingMail::query()->where('person_id', $kim->id)->sole()->status, 'the confirmation waits for an approval, as every mail of an assistant');
        $this->assertSame(2, $this->data($this->tool($token, 'import_bank_statement', $layout))['duplicates'], 'the same file again');
        $this->assertSame(2, Payment::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles(BankStatement::UPLOADS), 'bank data is not kept as a file');
        $this->assertSame(1, BankStatement::layout()['date'] ?? null, 'what the interface proposes stays as it was');

        $file = UploadedFile::fake()->createWithContent('march.csv', "Date;Amount;Reference\n02.03.2027;7,50;Later\n");
        $this->withToken($token)->post('/api/v1/bank-statements', ['file' => $file], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.imported', 1);
        $this->assertSame('march.csv', BankImport::query()->latest('id')->value('file_name'));
        $this->withToken($token)->postJson('/api/v1/bank-statements', ['content' => $csv, 'date_format' => 'Y'])->assertUnprocessable()->assertJsonValidationErrors('date_format');
        $this->withToken($this->token('finance:read'))->postJson('/api/v1/bank-statements', ['content' => $csv])->assertForbidden();
    }

    public function test_the_same_statement_is_not_read_with_other_columns(): void
    {
        $token = $this->token('finance:read', 'finance:write');
        $csv = "Date;Amount;Reference;Name;IBAN\n01.03.2027;50,00;Donation;Kim Berg;AT611904300234573201\n02.03.2027;70,00;Thanks;Lee Stone;AT021100000012345678\n";
        $send = fn (array $more = []) => $this->withToken($token)->postJson('/api/v1/bank-statements', ['content' => $csv] + $more);
        $send()->assertOk()->assertJsonPath('data.imported', 2);
        $send()->assertOk()->assertJsonPath('data.duplicates', 2);
        $send(['skip_rows' => 0])->assertOk()->assertJsonPath('data.duplicates', 2);
        $send(['columns' => ['iban' => null]])->assertUnprocessable()->assertJsonPath('message', 'This file was taken in on 01/03/2027 already, with these columns: Date 1, Amount 2, Reference 3, Name 4, IBAN 5, Date format 31.12.2027. With other columns its payments would come in a second time. Please give the same columns.');
        $this->assertSame([2, 12000], [Payment::query()->count(), (int) Payment::query()->sum('amount_cents')]);
        // The same account, named this time: still the same file.
        $send(['account' => Account::system('bank')->id])->assertOk()->assertJsonPath('data.duplicates', 2);
        $send(['account' => Account::system('bank')->id, 'columns' => ['iban' => null]])->assertUnprocessable();
        $this->assertSame(12000, (int) Payment::query()->sum('amount_cents'));
    }

    /** Read with the wrong columns: once nothing of it is left, the file can be read properly. */
    public function test_a_statement_read_with_wrong_columns_can_be_read_again_once_its_lines_are_gone(): void
    {
        $token = $this->token('finance:read', 'finance:write');
        $csv = "Date;Amount;Reference;Name\n01.03.2027;50,00;Donation;Kim Berg\n02.03.2027;70,00;Thanks;Lee Stone\n";
        $send = fn (array $columns = [], ?string $other = null) => $this->withToken($token)->postJson('/api/v1/bank-statements', ['content' => $other ?? $csv, 'columns' => $columns + ['iban' => null]]);
        $send(['reference' => 4, 'name' => 3])->assertOk()->assertJsonPath('data.imported', 2);
        $ignore = fn (Payment $payment) => app(Payments::class)->ignore($payment);
        $ignore(Payment::query()->oldest('id')->firstOrFail());
        $send()->assertUnprocessable(); // one is still there
        $ignore(Payment::query()->sole());
        $send()->assertOk()->assertJsonPath('data.imported', 2);
        $this->assertSame(['Donation', 'Thanks'], Payment::query()->orderBy('id')->pluck('reference')->all());

        // Outgoing lines count as well: they go to the bank reconciliation.
        Settings::set('use_accounting', '1');
        $paid = "Date;Amount;Reference;Name\n03.03.2027;-20,00;Rent;Town hall\n";
        $send([], $paid)->assertOk()->assertJsonPath('data.outgoing', 1);
        $send(['reference' => 4, 'name' => 3], $paid)->assertUnprocessable();
    }

    public function test_a_statement_taken_in_twice_at_the_same_moment_counts_known_lines(): void
    {
        Payment::creating(function (Payment $payment): void { // the other request stores the same line first
            if (DB::table('payments')->count() === 0) {
                DB::table('payments')->insert(['amount_cents' => 5000, 'paid_on' => '2027-03-01', 'hash' => $payment->hash, 'match' => 'unmatched']);
            }
        });
        $this->withToken($this->token('finance:read', 'finance:write'))->postJson('/api/v1/bank-statements', ['content' => "Date;Amount;Reference\n01.03.2027;50,00;A\n02.03.2027;70,00;B\n"])
            ->assertOk()->assertJsonPath('data.imported', 1)->assertJsonPath('data.duplicates', 1);
        $this->assertSame(2, Payment::query()->count());
    }

    public function test_the_files_of_a_request_belong_to_its_idempotency_key(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->token('finance:read', 'finance:write'), 'Idempotency-Key' => 'statement', 'Accept' => 'application/json'];
        $send = fn (string $line) => $this->post('/api/v1/bank-statements', ['file' => UploadedFile::fake()->createWithContent('a.csv', "Date;Amount;Reference\n".$line."\n")], $headers);
        $send('01.03.2027;50,00;A')->assertOk()->assertHeaderMissing('Idempotent-Replayed');
        $send('01.03.2027;50,00;A')->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $send('02.03.2027;70,00;B')->assertUnprocessable()->assertJsonPath('message', 'This Idempotency-Key was used for another request.');
    }

    public function test_files_taken_off_a_mailing_are_deleted(): void
    {
        $token = $this->token('mail:read', 'mail:write');
        $template = MailTemplate::query()->create(['name' => 'News', 'group' => 'general', 'subject' => 'Hello', 'html' => '<p>{{ recipient.full_name }}</p>']);
        $kim = Person::factory()->create();
        $id = $this->withToken($token)->postJson('/api/v1/mailings', ['name' => 'News', 'template' => $template->id, 'people' => [$kim->public_id]])->assertCreated()->json('data.id');
        $this->assertIsInt($id);
        $attach = fn (string $name) => $this->withToken($token)->postJson("/api/v1/mailings/{$id}/files", ['content' => base64_encode("%PDF-1.4\n%%EOF"), 'file_name' => $name])->assertCreated()->json('data.files');
        $kept = fn (): int => count(Storage::disk('local')->allFiles(Mailings::ATTACHMENTS));
        $first = data_get($attach('One.pdf'), 0);
        $attach('Two.pdf');
        $this->assertIsString($first);
        $this->withToken($token)->deleteJson("/api/v1/mailings/{$id}/files/{$first}")->assertOk();
        $this->assertSame(1, $kept());
        $this->withToken($token)->deleteJson("/api/v1/mailings/{$id}")->assertNoContent();
        $this->assertSame(0, $kept());
    }

    public function test_with_several_bank_accounts_the_statement_names_its_account(): void
    {
        $token = $this->token('finance:read', 'finance:write');
        Settings::set('use_accounting', '1');
        $main = Account::system('bank');
        $other = Account::query()->create(['name' => 'Savings bank', 'type' => $main->type, 'money' => 'bank', 'active' => true, 'iban' => 'AT611904300234573201', 'sort' => 900]);
        $body = ['content' => "Date;Amount;Reference\n02.03.2027;7,50;A\n"];
        $this->withToken($token)->postJson('/api/v1/bank-statements', $body)->assertUnprocessable()->assertJsonValidationErrors('account');
        $this->withToken($token)->postJson('/api/v1/bank-statements', $body + ['account' => 'Nothing'])->assertUnprocessable()->assertJsonValidationErrors('account');
        foreach ([$other->id, 'savings bank', 'AT61 1904 3002 3457 3201'] as $ref) {
            $this->withToken($token)->postJson('/api/v1/bank-statements', $body + ['account' => $ref])->assertOk();
        }
        $this->assertSame(['AT611904300234573201'], BankImport::query()->distinct()->pluck('account')->all());
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_reduced_place_needs_a_reason_and_the_right_to_finance(): void
    {
        $token = $this->token('events:read', 'events:write', 'finance:read', 'finance:write');
        $event = Event::query()->create(['title' => 'Camp', 'status' => 'open', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-08']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'kind' => 'participant', 'registered_by' => 'self', 'price_cents' => 40000]);
        $kim = Person::factory()->create(['birth_date' => '1990-01-01']);
        $place = Participation::query()->create(['event_id' => $event->id, 'person_id' => $kim->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);

        $this->tool($token, 'update_participation', ['id' => $place->id, 'price' => 100])->assertJsonPath('result.isError', true);
        $this->assertEquals(100, $this->data($this->tool($token, 'update_participation', ['id' => $place->id, 'price' => 100, 'price_reason' => 'Social fund']))['reduced_price']);
        $this->assertSame([10000, 'Social fund'], [$place->refresh()->price_cents, $place->price_reason]);
        $this->withToken($token)->patchJson("/api/v1/participations/{$place->id}", ['price' => 0, 'price_reason' => 'Free'])->assertOk()->assertJsonPath('data.reduced_price', 0);
        $this->withToken($token)->patchJson("/api/v1/participations/{$place->id}", ['price' => 1.005, 'price_reason' => 'Free'])->assertUnprocessable();
        $this->tool($token, 'update_participation', ['id' => $place->id, 'clear' => ['price']])->assertJsonPath('result.isError', false);
        $this->assertSame([null, null], [$place->refresh()->price_cents, $place->price_reason]);

        $events = $this->token('events:read', 'events:write');
        $this->withToken($events)->patchJson("/api/v1/participations/{$place->id}", ['price' => 5, 'price_reason' => 'x'])->assertForbidden();
        $this->assertNull($place->refresh()->price_cents);
        $this->withToken($events)->getJson("/api/v1/events/{$event->public_id}/participations")->assertOk()->assertJsonMissingPath('data.0.reduced_price');
        $this->assertSame(0, Invoice::query()->count());
    }
}
