<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\ArchivedInvoice;
use App\Models\AuditEvent;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\MembershipType;
use App\Models\Organisation;
use App\Models\OutgoingMail;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\OpeningBalance;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Finance\InvoiceArchive;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Finance\OpeningInvoices;
use App\Support\Finance\Payments;
use App\Support\Finance\Reminders;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Lists\ListTable;
use App\Support\People\Guardianships;
use App\Support\People\Memberships;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Open invoices taken over from the system used before ("opening invoices"): they keep their old number and days, send
 * nothing and book no income. Their open amount is a receivable of the opening (against the general fund), a payment books
 * bank to receivables, the income statement never counts them – the cash-basis report counts their payment in the year the
 * money comes in, as for every invoice from before the start. With and without the accounting.
 */
class OpeningInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private Person $alex;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-20 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        $this->alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $this->alex->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org']);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'toni@example.org');
    }

    private function startAccounting(): Period
    {
        Settings::set('use_accounting', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        app(DocumentBookings::class)->backfill();

        return Period::query()->sole();
    }

    /** @param  list<array{description: string, amount_cents: int, membership_type_id?: int|null, year?: int|null}>|null  $lines */
    private function takeOver(string $number = '2026-15', int $total = 34000, int $paid = 0, ?array $lines = null, string $issuedOn = '2026-11-10', ?string $dueOn = '2026-12-10'): Invoice
    {
        return app(OpeningInvoices::class)->takeOver($this->alex, ['number' => $number, 'issued_on' => $issuedOn, 'due_on' => $dueOn, 'paid_cents' => $paid,
            'lines' => $lines ?? [['description' => 'Membership fee 2026', 'amount_cents' => $total]]]);
    }

    /** @return list<array{string, string, int, int, string|null}> kind, account, debit, credit, person of the lines of the journal */
    private function journal(): array
    {
        return array_values(JournalLine::query()->with('entry', 'account')->orderBy('journal_entry_id')->orderBy('id')->get()
            ->map(fn (JournalLine $l) => [(string) $l->entry?->kind, (string) $l->account?->system_key, $l->debit_cents, $l->credit_cents, $l->person_id !== null ? 'Alex' : null])->all());
    }

    private function receivables(): int
    {
        $id = Account::system('receivables')->id;

        return (int) JournalLine::query()->where('account_id', $id)->where('person_id', $this->alex->id)->sum('debit_cents') - (int) JournalLine::query()->where('account_id', $id)->where('person_id', $this->alex->id)->sum('credit_cents');
    }

    /** @return array<string, int|null> */
    private static function rows(ListTable $table): array
    {
        $rows = [];
        foreach ($table->rows as $row) {
            $text = $row[1] ?? '';
            $rows[trim($row[0])] = $text === '' ? null : (int) round(((float) str_replace(['.', ',', ' ', ' ', '€'], ['', '.', '', '', ''], $text)) * 100);
        }

        return $rows;
    }

    public function test_it_keeps_its_old_number_and_days_sends_nothing_and_leaves_the_numbering_alone(): void
    {
        Settings::set(Webhooks::SETTING, '1'); // Off by default
        Webhook::query()->create(['name' => 'all', 'url' => 'https://hooks.example.org/kasmin', 'events' => ['*'], 'secret' => 'secret', 'active' => true]);
        $next = Invoices::nextNumber();
        $invoice = $this->takeOver();

        $this->assertSame(['2026-15', '2026-11-10', '2026-12-10', 'issued', true, 34000, 0], [$invoice->number, $invoice->issued_on?->toDateString(), $invoice->due_on?->toDateString(),
            $invoice->status, $invoice->opening, $invoice->openCents(), $invoice->paid_cents]);
        $this->assertSame(Invoices::creditorReference('2026-15'), $invoice->reference);
        $this->assertSame(0, OutgoingMail::query()->count(), 'no mail, no PDF mail');
        $this->assertSame(0, WebhookDelivery::query()->count(), 'no webhook');
        $this->assertSame($next, Invoices::nextNumber(), 'the own number range is not used');
        $own = app(Invoices::class)->issue(app(Invoices::class)->single($this->alex, [['description' => 'Kasmin', 'amount_cents' => 1000]]));
        $this->assertNotSame('2026-15', $own->number);

        // The number exists as an invoice (an invoice of the archive is replaced instead: see below).
        foreach (['2026-15', $own->number] as $taken) {
            try {
                $this->takeOver((string) $taken);
                $this->fail('A number that exists is refused: '.$taken);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('number', $e->errors());
            }
        }
        // Nothing open, a day in the future, a due day before the invoice day.
        $wrongs = ['nothing open' => fn () => $this->takeOver('2026-99', paid: 34000), 'in the future' => fn () => $this->takeOver('2026-99', issuedOn: '2027-02-01'),
            'due before' => fn () => $this->takeOver('2026-99', dueOn: '2026-11-01')];
        foreach ($wrongs as $what => $wrong) {
            try {
                $wrong();
                $this->fail('refused: '.$what);
            } catch (ValidationException) {
                $this->assertFalse(Invoice::query()->where('number', '2026-99')->exists());
            }
        }
    }

    public function test_with_the_accounting_340_open_then_340_paid_books_the_opening_and_bank_to_receivables_never_income(): void
    {
        $period = $this->startAccounting();
        $invoice = $this->takeOver();

        // Part of the opening, on the start day: receivables of the payer against the general fund.
        $opening = JournalEntry::query()->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->sole();
        $this->assertSame(['opening', '2027-01-01', '2026-15'], [$opening->kind, $opening->date->toDateString(), $opening->receipt]);
        $this->assertSame([['opening', 'receivables', 34000, 0, 'Alex'], ['opening', 'funds', 0, 34000, null]], $this->journal());
        $this->assertSame(34000, $this->receivables());
        $check = app(OpeningBalance::class)->check([]);
        $this->assertSame(0, $check['difference'], 'the opening balance sheet stays balanced');
        $receivables = array_values(array_filter(app(OpeningBalance::class)->rows(), fn (array $r) => $r['account']->system_key === 'receivables'));
        $this->assertSame(34000, $receivables[0]['cents'] ?? null);

        // Paid in February: bank to receivables.
        $this->travelTo(Carbon::parse('2027-02-03 10:00'));
        app(Payments::class)->record($invoice->refresh(), 34000, Carbon::parse('2027-02-03'));
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame([['payment', 'bank', 34000, 0, null], ['payment', 'receivables', 0, 34000, 'Alex']], array_slice($this->journal(), 2));
        $this->assertSame(0, $this->receivables());
        $this->assertFalse(JournalLine::query()->whereIn('account_id', Account::query()->whereIn('type', ['income', 'expense'])->select('id'))->exists(), 'never income');
        $income = self::rows(app(Reports::class)->incomeStatement($period));
        $this->assertSame(0, $income['Result'] ?? null);
        // The cash-basis report: income of the year the money came in, as every invoice from before the start.
        $cash = self::rows(app(AnnualReports::class)->incomeAndExpenditure($period));
        $this->assertSame([34000, 34000, 0], [$cash['Other income'] ?? null, $cash['Total income'] ?? null, $cash['Check (must be 0)'] ?? null]);
    }

    public function test_a_partly_paid_invoice_owes_the_rest_and_its_credit_note_takes_the_opening_back(): void
    {
        $this->startAccounting();
        $invoice = $this->takeOver(paid: 10000);
        $this->assertSame(['partially_paid', 10000, 24000, 10000], [$invoice->status, $invoice->paid_cents, $invoice->openCents(), $invoice->opening_paid_cents]);
        $this->assertSame([['opening', 'receivables', 24000, 0, 'Alex'], ['opening', 'funds', 0, 24000, null]], $this->journal());

        // A part of the rest comes in, then the rest.
        app(Payments::class)->record($invoice->refresh(), 4000, Carbon::parse('2027-01-20'));
        $this->assertSame([14000, 20000, 'partially_paid'], [$invoice->refresh()->paid_cents, $invoice->openCents(), $invoice->status]);
        $this->assertSame(20000, $this->receivables());

        // Cancelled: the credit note takes back what the opening holds, not income; the payment becomes a credit.
        $credit = app(Invoices::class)->cancel($invoice->refresh(), 'Left the club');
        $this->assertFalse($credit->opening);
        $this->assertNotSame('2026-15', $credit->number);
        $lines = JournalEntry::query()->where('kind', 'credit_note')->sole()->lines()->with('account')->get()->map(fn (JournalLine $l) => [(string) $l->account?->system_key, $l->debit_cents, $l->credit_cents])->all();
        $this->assertSame([['receivables', 0, 24000], ['funds', 24000, 0]], $lines);
        $this->assertSame(0, $this->receivables());
        $this->assertFalse(JournalLine::query()->whereIn('account_id', Account::query()->whereIn('type', ['income', 'expense'])->select('id'))->exists());
    }

    public function test_only_invoices_first_then_the_accounting_brings_it_into_the_opening(): void
    {
        Settings::set('use_accounting', '0');
        $before = $this->takeOver('2026-15', paid: 5000);
        $after = $this->takeOver('2027-3', 12000, issuedOn: '2027-01-05', dueOn: null); // the old system was used into January
        $this->assertSame('2027-01-19', $after->due_on?->toDateString(), 'without a due date: the payment term of the settings');
        $this->assertSame(0, JournalEntry::query()->count());

        $this->startAccounting();
        $this->assertSame(['2026-15' => 29000, '2027-3' => 12000], JournalEntry::query()->where('kind', 'opening')->whereNotNull('receipt')->orderBy('id')->get()
            ->mapWithKeys(fn (JournalEntry $e) => [(string) $e->receipt => (int) $e->lines()->sum('debit_cents')])->all());
        $this->assertTrue(JournalEntry::query()->where('kind', 'opening')->get()->every(fn (JournalEntry $e) => $e->date->toDateString() === '2027-01-01'));
        $this->assertSame(41000, $this->receivables());
        $this->assertSame(0, app(OpeningBalance::class)->check([])['difference']);
        // Booking missing documents again changes nothing.
        $count = JournalEntry::query()->count();
        app(DocumentBookings::class)->backfill();
        $this->assertSame($count, JournalEntry::query()->count());
        $this->assertTrue($before->refresh()->opening);
    }

    public function test_the_bank_import_reminders_and_the_portal_treat_it_as_an_own_invoice(): void
    {
        $invoice = $this->takeOver();
        // The bank statement names the old number.
        $payment = Payment::query()->create(['amount_cents' => 34000, 'paid_on' => '2027-01-19', 'method' => 'bank', 'reference' => 'Rechnung 2026-15 Ash', 'payer_name' => 'Alex Ash', 'match' => 'unmatched']);
        [$found, $certain] = app(Payments::class)->match($payment);
        $this->assertSame([$invoice->id, true], [$found?->id, $certain]);
        // Overdue since December: the reminder of its level, once.
        Settings::set('invoice_overdue_days', '7,21');
        $due = app(Reminders::class)->pending();
        $this->assertSame([[$invoice->id, 'overdue', -21]], array_map(fn (array $r) => [$r['invoice']->id, $r['kind'], $r['days']], $due));
        // The portal of the payer lists it as open with its old number.
        $this->actingAs(self::loginAddress($this->alex->id, 'alex@example.org'));
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->get(route('portal'))->assertOk()->assertSee('2026-15');
        $this->get(route('portal.invoice.pdf', ['invoice' => $invoice->id]))->assertOk();
    }

    public function test_a_line_of_the_membership_fee_of_a_year_keeps_the_fee_run_from_invoicing_it_again(): void
    {
        $type = MembershipType::query()->create(['name' => 'Member', 'pays_fee' => true, 'fee_cents' => 6000]);
        Memberships::add($this->alex, $type, '2015-01-01', null, 0);
        $this->assertCount(1, app(MembershipFees::class)->pending(2026));
        $invoice = $this->takeOver(lines: [['description' => 'Membership fee 2026', 'amount_cents' => 6000, 'membership_type_id' => $type->id, 'year' => 2026]]);
        $this->assertSame('membership-2026', $invoice->installment_key);
        $this->assertCount(0, app(MembershipFees::class)->pending(2026));
        $this->assertCount(1, app(MembershipFees::class)->pending(2027));
    }

    public function test_rest_and_mcp_take_it_over_with_the_payer_of_the_import(): void
    {
        $this->startAccounting();
        app(PeopleImporter::class)->import([['source_id' => 'W-17', 'first_name' => 'Kim', 'last_name' => 'Kale', 'email' => 'kim@example.org']], 'webling');
        $kim = Person::query()->where('first_name', 'Kim')->sole();
        $token = ApiToken::issue($this->admin, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $body = ['source' => 'webling', 'source_id' => 'W-17', 'number' => 'W-2026-41', 'issued_on' => '2026-10-01', 'due_on' => '2026-10-31', 'paid' => 20,
            'lines' => [['description' => 'Camp 2026', 'amount' => 120]]];
        $this->withToken($token)->postJson('/api/v1/invoices/opening', $body)->assertCreated()
            ->assertJsonPath('data.number', 'W-2026-41')->assertJsonPath('data.status', 'overdue')->assertJsonPath('data.open', 100)
            ->assertJsonPath('data.taken_over', true)->assertJsonPath('data.paid_before', 20)->assertJsonPath('data.issued_on', '2026-10-01');
        $this->assertSame($kim->id, Invoice::query()->where('number', 'W-2026-41')->value('payer_id'));
        // The same number again, and a payer that is not given clearly.
        $this->withToken($token)->postJson('/api/v1/invoices/opening', $body)->assertStatus(422)->assertJsonValidationErrors('number');
        $this->withToken($token)->postJson('/api/v1/invoices/opening', ['payer' => $kim->public_id] + $body)->assertStatus(422)->assertJsonValidationErrors('payer');
        $this->withToken($token)->postJson('/api/v1/invoices/opening', ['source_id' => 'nobody'] + $body)->assertStatus(422)->assertJsonValidationErrors('source_id');

        // With the PDF of the old system, as a file.
        $pdf = UploadedFile::fake()->createWithContent('old.pdf', "%PDF-1.4\n% old invoice\n");
        $id = $this->withToken($token)->post('/api/v1/invoices/opening', ['payer' => $kim->public_id, 'number' => 'W-2026-42', 'issued_on' => '2026-10-02',
            'lines' => [['description' => 'Fee', 'amount' => '60']], 'pdf' => $pdf], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.has_original_pdf', true)->json('data.id');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin);
        $this->get(route('admin.invoices.original-pdf', ['invoice' => $id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // MCP passes the call on.
        $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'take_over_invoice', 'arguments' => [
                'payer' => $kim->public_id, 'number' => 'W-2026-43', 'issued_on' => '2026-12-01', 'lines' => [['description' => 'Fee 2027', 'amount' => 60]],
            ]]])->assertOk();
        $text = $answer->json('result.content.0.text');
        $this->assertFalse((bool) $answer->json('result.isError'), is_string($text) ? $text : '');
        $this->assertTrue(Invoice::query()->where('number', 'W-2026-43')->sole()->opening);
        // Without finance:write: refused.
        $read = ApiToken::issue($this->admin, 'reader', ['finance:read'])['plain'];
        $this->withToken($read)->postJson('/api/v1/invoices/opening', ['number' => 'X'] + $body)->assertForbidden();
        $this->assertSame(0, OutgoingMail::query()->count());
    }

    public function test_the_list_of_invoices_takes_it_over_and_its_page_says_so(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin);
        Livewire::test(ListInvoices::class)->callAction('take_over', data: [
            'recipient' => 'person', 'payer_id' => $this->alex->id, 'number' => '2026-15', 'issued_on' => '2026-11-10', 'due_on' => '2026-12-10', 'paid' => '100',
            'lines' => [['description' => 'Membership fee 2026', 'amount' => '340']],
        ])->assertHasNoActionErrors()->assertNotified(__('finance.opening.done', ['number' => '2026-15']));
        $invoice = Invoice::query()->where('number', '2026-15')->sole();
        $this->assertSame([true, 10000, 24000], [$invoice->opening, $invoice->opening_paid_cents, $invoice->openCents()]);
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertOk()->assertSee(__('finance.opening.taken_over'));
        // The same number again: a message, nothing made.
        Livewire::test(ListInvoices::class)->callAction('take_over', data: [
            'recipient' => 'person', 'payer_id' => $this->alex->id, 'number' => '2026-15', 'issued_on' => '2026-11-10', 'lines' => [['description' => 'Again', 'amount' => '10']],
        ])->assertNotified(__('finance.opening.number_taken', ['number' => '2026-15']));
        $this->assertSame(1, Invoice::query()->count());
    }

    private function payment(string $reference, int $cents): Payment
    {
        return Payment::query()->create(['amount_cents' => $cents, 'paid_on' => '2027-01-19', 'method' => 'bank', 'reference' => $reference, 'payer_name' => 'Somebody', 'match' => 'unmatched']);
    }

    public function test_the_bank_import_does_not_take_a_plain_old_number_for_a_year_or_a_day(): void
    {
        $own = app(Invoices::class)->issue(app(Invoices::class)->single($this->alex, [['description' => 'Fee', 'amount_cents' => 6000]]));
        $year = $this->takeOver('2027', 6000);
        $day = $this->takeOver('15', 6000);
        $payments = app(Payments::class);

        // "Membership fee 2027 R…": Kasmin's invoice, not the old invoice 2027.
        [$found, $certain] = $payments->match($this->payment('Mitgliedsbeitrag 2027 '.$own->number, 6000));
        $this->assertSame([$own->id, true], [$found?->id, $certain]);
        // "Invoice of 15.03.2027": neither the old invoice 15 nor 2027 by their number.
        [$found] = $payments->match($this->payment('Rechnung vom 15.03.2027', 6000));
        $this->assertNotContains($found?->id, [$year->id, $day->id]);
        // By its RF reference a plain old number is still found.
        [$found, $certain] = $payments->match($this->payment((string) $year->reference, 6000));
        $this->assertSame([$year->id, true], [$found?->id, $certain]);

        // Two numbers named equally clearly: only a suggestion; the RF reference before a number; the longer number before a shorter one.
        $a = $this->takeOver('W-100', 5000);
        $b = $this->takeOver('W-101', 7000);
        $c = $this->takeOver('W-1011', 7000);
        [$found, $certain] = $payments->match($this->payment('W-100 und W-101', 5000));
        $this->assertTrue($found !== null && in_array($found->id, [$a->id, $b->id], true) && ! $certain);
        [$found, $certain] = $payments->match($this->payment('W-100 '.$b->reference, 7000));
        $this->assertSame([$b->id, true], [$found?->id, $certain]);
        [$found, $certain] = $payments->match($this->payment('W-1011 W-100', 5000));
        $this->assertSame([$c->id, true], [$found?->id, $certain]);
    }

    public function test_the_fee_of_a_child_is_the_line_of_the_child(): void
    {
        $type = MembershipType::query()->create(['name' => 'Youth', 'pays_fee' => true, 'fee_cents' => 4000, 'fee_due_days' => 30]);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2015-05-05']);
        app(Guardianships::class)->add($kim, $this->alex, 'admin');
        Memberships::add($kim, $type, '2020-01-01', null, 0);
        $fee = [['description' => 'Youth fee 2026 Kim', 'amount_cents' => 4000, 'membership_type_id' => $type->id, 'year' => 2026]];

        // Without a person: the one child with such a membership; due by the payment term of the type.
        $invoice = $this->takeOver('2026-40', lines: $fee, dueOn: null);
        $this->assertSame($kim->id, $invoice->lines()->sole()->person_id);
        $this->assertSame('2026-12-10', $invoice->due_on?->toDateString());
        $this->assertCount(0, app(MembershipFees::class)->pending(2026));
        // The paying person has no such membership: refused; as a second child with one makes it ambiguous.
        foreach ([fn () => $this->takeOver('2026-41', lines: [['person_id' => $this->alex->id] + $fee[0]]), fn () => $this->takeOver('2026-42', lines: [['year' => 2019] + $fee[0]])] as $wrong) {
            try {
                $wrong();
                $this->fail('a fee without the membership is refused');
            } catch (ValidationException $e) {
                $this->assertSame([__('finance.opening.line_fee_member')], $e->errors()['lines.0'] ?? null);
            }
        }
        $lea = Person::factory()->create(['first_name' => 'Lea', 'last_name' => 'Ash', 'birth_date' => '2016-05-05']);
        app(Guardianships::class)->add($lea, $this->alex, 'admin');
        Memberships::add($lea, $type, '2021-01-01', null, 0);
        $this->expectException(ValidationException::class);
        $this->takeOver('2026-43', lines: [['year' => 2027] + $fee[0]]);
    }

    public function test_the_fee_of_a_child_in_the_interface_and_over_rest(): void
    {
        $type = MembershipType::query()->create(['name' => 'Youth', 'pays_fee' => true, 'fee_cents' => 4000]);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2015-05-05']);
        app(Guardianships::class)->add($kim, $this->alex, 'admin');
        Memberships::add($kim, $type, '2020-01-01', null, 0);
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin);
        Livewire::test(ListInvoices::class)->callAction('take_over', data: [
            'recipient' => 'person', 'payer_id' => $this->alex->id, 'number' => '2026-15', 'issued_on' => '2026-11-10',
            'lines' => [['description' => 'Youth fee 2026', 'amount' => '40', 'person_id' => $kim->id, 'membership_type_id' => $type->id, 'year' => '2026']],
        ])->assertHasNoActionErrors()->assertNotified(__('finance.opening.done', ['number' => '2026-15']));
        $this->assertSame($kim->id, Invoice::query()->where('number', '2026-15')->sole()->lines()->sole()->person_id);

        $token = ApiToken::issue($this->admin, 'assistant', ['finance:write'])['plain'];
        $body = ['payer' => $this->alex->public_id, 'number' => '2026-16', 'issued_on' => '2026-11-10', 'lines' => [['description' => 'Fee 2025', 'amount' => 40, 'person' => $this->alex->public_id, 'membership_type' => 'Youth', 'year' => 2025]]];
        $this->withToken($token)->postJson('/api/v1/invoices/opening', $body)->assertStatus(422)->assertJsonValidationErrors('lines.0');
        $body['lines'][0]['person'] = $kim->public_id;
        $this->withToken($token)->postJson('/api/v1/invoices/opening', $body)->assertCreated();
    }

    public function test_a_takeover_replaces_the_open_invoice_of_the_archive_and_the_archive_import_skips_what_is_taken_over_or_open(): void
    {
        Storage::disk('local')->put(ArchivedInvoice::DIRECTORY.'/old-a7.pdf', "%PDF-1.4\n% A-7\n");
        $archived = ArchivedInvoice::query()->create(['number' => 'A-7', 'total_cents' => 34000, 'status' => 'open', 'pdf_path' => ArchivedInvoice::DIRECTORY.'/old-a7.pdf']);
        $invoice = $this->takeOver('A-7');
        $this->assertNull(ArchivedInvoice::query()->find($archived->id));
        $this->assertSame(ArchivedInvoice::DIRECTORY.'/old-a7.pdf', $invoice->original_pdf_path, 'its PDF is kept');
        $this->assertTrue(Storage::disk('local')->exists(ArchivedInvoice::DIRECTORY.'/old-a7.pdf'));
        $this->assertSame(1, AuditEvent::query()->where('action', 'invoice_archive.replaced')->count());

        $file = tempnam(sys_get_temp_dir(), 'archive');
        file_put_contents((string) $file, "number;date;name;amount;status\nA-7;2026-11-10;Alex Ash;340,00;paid\nA-8;2026-11-11;Alex Ash;20,00;offen\nA-9;2026-11-12;Alex Ash;30,00;bezahlt\n");
        $result = app(InvoiceArchive::class)->import((string) $file, 'archive.csv');
        @unlink((string) $file);
        $this->assertSame(1, $result['imported']);
        $this->assertSame(['A-9'], ArchivedInvoice::query()->pluck('number')->all());
        $this->assertSame([__('finance.archive.is_invoice', ['row' => 2, 'number' => 'A-7']), __('finance.archive.is_open', ['row' => 3, 'number' => 'A-8'])], $result['skipped']);
    }

    public function test_an_organisation_switched_off_is_refused_with_a_message(): void
    {
        $firm = Organisation::query()->create(['name' => 'Old Firm', 'active' => false]);
        try {
            app(OpeningInvoices::class)->takeOver($firm, ['number' => 'F-1', 'issued_on' => '2026-11-10', 'lines' => [['description' => 'Hall', 'amount_cents' => 10000]]]);
            $this->fail('refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('organisation', $e->errors());
        }
        $token = ApiToken::issue($this->admin, 'assistant', ['finance:write'])['plain'];
        $this->withToken($token)->postJson('/api/v1/invoices/opening', ['organisation' => 'Old Firm', 'number' => 'F-1', 'issued_on' => '2026-11-10', 'lines' => [['description' => 'Hall', 'amount' => 100]]])
            ->assertStatus(422)->assertJsonValidationErrors('organisation');
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_the_number_is_part_of_the_insert_and_a_long_number_gets_no_rf_reference(): void
    {
        $numbers = [];
        Invoice::creating(function (Invoice $invoice) use (&$numbers): void {
            $numbers[] = $invoice->number;
        });
        $short = $this->takeOver('2026-15');
        $long = $this->takeOver('WEBLING-2026-0000123456789', 1000);
        $this->assertSame(['2026-15', 'WEBLING-2026-0000123456789'], $numbers, 'the unique number decides between two takeovers at once');
        $this->assertSame(Invoices::creditorReference('2026-15'), $short->reference);
        $this->assertNull($long->reference);
        $this->assertNotNull(OpeningInvoices::reference('ABCDEFGHIJ0123456789K'));
        $this->assertNull(OpeningInvoices::reference('ABCDEFGHIJ0123456789KL'));
    }

    public function test_a_payment_from_before_the_start_on_a_taken_over_invoice_leaves_the_income_of_the_other_invoice_where_it_is(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        Settings::set('use_accounting', '0');
        $events = Account::query()->where('name', 'Income from events')->firstOrFail();
        $fees = Account::query()->where('name', 'Membership fees')->firstOrFail();
        $w1 = app(OpeningInvoices::class)->takeOver($this->alex, ['number' => 'W-1', 'issued_on' => '2026-10-01', 'lines' => [['description' => 'Old fee', 'amount_cents' => 10000, 'revenue_account_id' => $fees->id]]]);
        $r5 = app(Invoices::class)->issue(app(Invoices::class)->single($this->alex, [['description' => 'Camp', 'amount_cents' => 5000, 'revenue_account_id' => $events->id]]));
        $this->travelTo(Carbon::parse('2026-12-10 10:00'));
        app(Payments::class)->record($w1->refresh(), 4000, Carbon::parse('2026-12-10'));
        $this->travelTo(Carbon::parse('2027-01-10 10:00'));
        $period = $this->startAccounting();
        $this->assertSame(11000, $this->receivables());

        app(Payments::class)->record($r5->refresh(), 5000, Carbon::parse('2027-01-10'));
        $cash = self::rows(app(AnnualReports::class)->incomeAndExpenditure($period));
        $this->assertSame([5000, null, 5000, 0], [$cash['Income from events'] ?? null, $cash['Membership fees'] ?? null, $cash['Total income'] ?? null, $cash['Check (must be 0)'] ?? null]);
        // The rest of W-1 is income of its account when it comes in.
        app(Payments::class)->record($w1->refresh(), 6000, Carbon::parse('2027-01-11'));
        $cash = self::rows(app(AnnualReports::class)->incomeAndExpenditure($period));
        $this->assertSame([5000, 6000, 11000, 0], [$cash['Income from events'] ?? null, $cash['Membership fees'] ?? null, $cash['Total income'] ?? null, $cash['Check (must be 0)'] ?? null]);
    }
}
