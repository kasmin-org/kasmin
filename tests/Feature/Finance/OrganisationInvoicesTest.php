<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Organisations\Pages\ManageOrganisations;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OpeningItem;
use App\Models\Organisation;
use App\Models\OutgoingMail;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Refund;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Credits;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Finance\Reminders;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * V11: organisations of the address book (firms, organisers, municipalities) as recipients of invoices and credit notes,
 * in one address book with the suppliers – the example of docs/admin/organisations.md: the riding club invoices the
 * municipality of Hilltown 1,200.00 for a performance.
 */
class OrganisationInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private Organisation $town;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        $this->town = app(Organisations::class)->create(['name' => 'Municipality of Hilltown', 'is_customer' => true, 'contact_person' => 'Robin Clerk',
            'address' => "Town hall\nMain square 1\n1234 Hilltown", 'email' => 'office@hilltown.example', 'vat_id' => 'atu 1234 5678']);
    }

    private function actAsAdmin(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
    }

    private function performance(?Organisation $to = null): Invoice
    {
        return app(Invoices::class)->single($to ?? $this->town, [['description' => 'Performance at the town festival', 'amount_cents' => 120000]]);
    }

    /** @return list<string> the lines of an entry as "account: +debit/-credit (person or organisation)" */
    private function lines(JournalEntry $entry): array
    {
        return array_values($entry->lines()->get()->map(function (JournalLine $l) {
            $account = Account::query()->findOrFail($l->account_id);
            $who = $l->organisation_id !== null ? ' ('.Organisation::query()->whereKey($l->organisation_id)->value('name').')' : ($l->person_id !== null ? ' (person '.$l->person_id.')' : '');

            return ($account->system_key ?? $account->name).': '.($l->debit_cents > 0 ? '+'.$l->debit_cents : '-'.$l->credit_cents).$who;
        })->all());
    }

    public function test_the_address_book_keeps_suppliers_and_customers_with_one_name_each(): void
    {
        $service = app(Organisations::class);
        $this->assertSame(['ATU12345678', "Attn. Robin Clerk\nTown hall\nMain square 1\n1234 Hilltown"], [$this->town->vat_id, $this->town->addressLines()]);
        $this->assertTrue($this->town->is_customer);
        $this->assertFalse($this->town->is_supplier);

        $refused = function (callable $change, string $text) {
            try {
                $change();
                $this->fail('refused: '.$text);
            } catch (AccountingException $e) {
                $this->assertStringContainsString($text, $e->getMessage());
            }
        };
        $refused(fn () => $service->create(['name' => 'Nobody']), 'at least one');
        $refused(fn () => $service->create(['name' => 'municipality of HILLTOWN', 'is_supplier' => true]), 'already has this name');
        $refused(fn () => $service->update($this->town, ['is_customer' => false]), 'at least one');

        // One entry can be both: the municipality also rents the club its hall.
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $service->update($this->town, ['is_supplier' => true, 'iban' => 'AT48 3200 0000 1234 5864']);
        app(SupplierInvoices::class)->enter($this->town->refresh(), ['number' => 'H-7', 'issued_on' => '2027-03-01', 'amount_cents' => 30000, 'text' => 'Hall']);
        $this->performance();
        $refused(fn () => $service->update($this->town->refresh(), ['is_supplier' => false]), 'stays a supplier');
        $refused(fn () => $service->update($this->town->refresh(), ['is_customer' => false]), 'stays a customer');
        $refused(fn () => $service->delete($this->town), 'cannot be deleted');
        $this->assertSame(['receivable' => 0, 'payable' => 30000], Organisations::open($this->town), 'the draft is not owed yet');

        // A supplier invoice makes an organisation a supplier, an invoice a customer.
        $shop = $service->create(['name' => 'Corner shop', 'is_customer' => true]);
        app(SupplierInvoices::class)->enter($shop, ['number' => 'C-1', 'issued_on' => '2027-03-02', 'amount_cents' => 1000, 'text' => 'Ropes']);
        $this->assertTrue($shop->refresh()->is_supplier);
        $unused = $service->create(['name' => 'Unused', 'is_supplier' => true]);
        $service->delete($unused);
        $this->assertFalse(Organisation::query()->whereKey($unused->id)->exists());
    }

    public function test_an_invoice_to_an_organisation_keeps_name_address_and_vat_number_and_goes_to_its_mailbox(): void
    {
        $invoice = $this->performance();
        $this->assertSame([null, $this->town->id, 'Municipality of Hilltown', "Attn. Robin Clerk\nTown hall\nMain square 1\n1234 Hilltown", 'ATU12345678'],
            [$invoice->payer_id, $invoice->organisation_id, $invoice->payer_name, $invoice->payer_address, $invoice->payer_vat_id]);
        app(Invoices::class)->issue($invoice);
        // What the invoice says never changes, also when the address book does.
        app(Organisations::class)->update($this->town, ['address' => "New town hall\n1234 Hilltown", 'vat_id' => 'ATU99999999']);
        $this->assertSame('ATU12345678', $invoice->refresh()->payer_vat_id);
        $this->expectsPdfWith($invoice, ['Municipality of Hilltown', 'Attn. Robin Clerk', 'Main square 1', 'VAT number of the recipient', 'ATU12345678']);

        $this->assertTrue(app(Invoices::class)->send($invoice));
        $mail = OutgoingMail::query()->sole();
        $this->assertEquals(['office@hilltown.example', 'Municipality of Hilltown', $this->town->id, null], [$mail->to_address, $mail->to_name, $mail->organisation_id, $mail->person_id]);
        $this->assertStringContainsString('Hello Robin Clerk,', $mail->text);
        $this->assertEquals([['invoice_id' => $invoice->id, 'paid' => false]], $mail->attachments);
        $this->assertStringNotContainsString('/mail/preferences/', $mail->html, 'an organisation has no mail settings');

        // Switched off, it gets no new invoice; without an e-mail address nothing is mailed.
        app(Organisations::class)->update($this->town, ['active' => false]);
        $this->expectException(RuntimeException::class);
        try {
            $this->performance($this->town->refresh());
        } finally {
            $this->assertSame(1, Invoice::query()->count());
        }
    }

    /** @param  list<string>  $texts */
    private function expectsPdfWith(Invoice $invoice, array $texts): void
    {
        $html = view('pdf.invoice', ['invoice' => $invoice->load('lines'), 'paid' => false, 'qr' => null, 'org' => InvoicePdf::organisation(), 'locale' => 'en'])->render();
        foreach ($texts as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringStartsWith('%PDF', app(InvoicePdf::class)->render($invoice));
    }

    public function test_payments_credits_and_the_credit_note_belong_to_the_organisation_and_are_booked_per_organisation(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $invoice = app(Invoices::class)->issue($this->performance());
        $receivables = Account::system('receivables');
        $this->assertSame(['receivables: +120000 (Municipality of Hilltown)', 'other_income: -120000'],
            $this->lines(JournalEntry::query()->where('kind', 'invoice')->sole()));

        // Paid 1,250.00: 50.00 too much becomes a credit of the municipality with a refund proposal.
        app(Payments::class)->record($invoice, 125000, Carbon::parse('2027-03-20'));
        $this->assertSame('paid', $invoice->refresh()->status);
        $credit = Payment::query()->where('match', 'credit')->sole();
        $this->assertSame([5000, $this->town->id, null], [$credit->amount_cents, $credit->organisation_id, $credit->payer_id]);
        $this->assertSame(['receivable' => -5000, 'payable' => 0], Organisations::open($this->town));
        $confirmation = OutgoingMail::query()->where('organisation_id', $this->town->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString('office@hilltown.example', $confirmation->to_address);
        $this->assertSame(0, (int) JournalLine::query()->where('account_id', $receivables->id)->where('organisation_id', $this->town->id)->sum('debit_cents')
            - (int) JournalLine::query()->where('account_id', $receivables->id)->where('organisation_id', $this->town->id)->sum('credit_cents'), 'nothing open');
        $credits = Account::system('credits');
        $this->assertSame(5000, (int) JournalLine::query()->where('account_id', $credits->id)->where('organisation_id', $this->town->id)->sum('credit_cents'));
        $open = app(Reports::class)->openItems(Carbon::parse('2027-03-31'));
        $this->assertContains([$credits->name, 'Municipality of Hilltown', '50,00 €'], $open->rows);

        // The credit is paid back: from the credits of the municipality.
        $refund = Refund::query()->where('payment_id', $credit->id)->sole();
        $this->assertSame([null, 5000], [$refund->payer_id, $refund->amount_cents]);
        app(Credits::class)->markRefunded($refund, Carbon::parse('2027-03-25'));
        $this->assertSame(['credits: +5000 (Municipality of Hilltown)', 'bank: -5000'], $this->lines(JournalEntry::query()->where('kind', 'refund')->sole()));

        // Cancelled: the credit note is the organisation's, its payment a credit of the municipality again.
        $note = app(Invoices::class)->cancel($invoice, 'Festival called off');
        $this->assertSame([$this->town->id, 'ATU12345678', -120000], [$note->organisation_id, $note->payer_vat_id, $note->total_cents]);
        $this->assertSame(['receivables: -120000 (Municipality of Hilltown)', 'other_income: +120000'], $this->lines(JournalEntry::query()->where('kind', 'credit_note')->sole()));
        $this->assertSame([$this->town->id], Payment::query()->where('match', 'credit')->whereNull('invoice_id')->pluck('organisation_id')->unique()->values()->all());
        $this->assertSame([], $invoice->payments()->pluck('id')->all());
    }

    public function test_reminders_and_their_fee_go_to_the_organisation(): void
    {
        Settings::set('invoice_overdue_fees', '5;10');
        $invoice = app(Invoices::class)->issue($this->performance());
        $this->travelTo(Carbon::parse((string) $invoice->due_on?->toDateString())->addDays(8)->setTime(9, 0));
        $pending = app(Reminders::class)->pending();
        $this->assertCount(1, $pending);
        $this->assertTrue(app(Reminders::class)->send($invoice, $pending[0]['kind'], $pending[0]['days']));
        $fee = Invoice::query()->whereNotNull('fee_for_id')->sole();
        $this->assertSame([$this->town->id, null, 500], [$fee->organisation_id, $fee->payer_id, $fee->total_cents]);
        $mail = OutgoingMail::query()->where('organisation_id', $this->town->id)->latest('id')->firstOrFail();
        $this->assertCount(2, $mail->attachments ?? []);
    }

    public function test_an_invoice_from_before_the_start_is_an_open_item_of_the_organisation_in_the_opening(): void
    {
        $invoice = app(Invoices::class)->issue($this->performance());
        $this->travelTo(Carbon::parse('2027-04-02 12:00'));
        app(Periods::class)->create('2027-Q2', '2027-04-01', '2027-12-31');
        app(DocumentBookings::class)->backfill();
        $item = OpeningItem::query()->where('source_id', $invoice->id)->sole();
        $this->assertSame([$this->town->id, null, 120000], [$item->organisation_id, $item->person_id, $item->cents]);
        $opening = JournalEntry::query()->where('kind', 'opening')->sole();
        $this->assertContains('receivables: +120000 (Municipality of Hilltown)', $this->lines($opening));
        // Paid after the start: the payment leaves the receivables of the municipality.
        $this->travelTo(Carbon::parse('2027-04-06 12:00'));
        app(Payments::class)->record($invoice->refresh(), 120000, Carbon::parse('2027-04-05'));
        $payment = JournalEntry::query()->where('kind', 'payment')->sole();
        $this->assertSame(['bank: +120000', 'receivables: -120000 (Municipality of Hilltown)'], $this->lines($payment));
    }

    public function test_typed_bookings_name_an_organisation_only_on_receivables_and_credits(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $journal = app(Journal::class);
        $entry = $journal->post(['date' => '2027-03-01', 'text' => 'Opening of the municipality'], [
            ['account' => Account::system('receivables'), 'debit' => 30000, 'organisation_id' => $this->town->id],
            ['account' => 'funds', 'credit' => 30000],
        ]);
        $this->assertSame(['receivables: +30000 (Municipality of Hilltown)', 'funds: -30000'], $this->lines($entry));
        $this->expectException(AccountingException::class);
        $journal->post(['date' => '2027-03-01', 'text' => 'Both'], [
            ['account' => Account::system('receivables'), 'debit' => 100, 'organisation_id' => $this->town->id, 'person_id' => $this->admin->id],
            ['account' => 'funds', 'credit' => 100],
        ]);
    }

    public function test_the_admin_interface_makes_invoices_to_organisations_and_keeps_the_address_book(): void
    {
        $this->actAsAdmin();
        $this->get('/admin/organisations')->assertOk()->assertSee('Municipality of Hilltown')->assertSee('New organisation')->assertSee('Customer');
        Livewire::test(ManageOrganisations::class)->callAction('create', ['name' => 'Rapid Coaches', 'is_supplier' => true, 'is_customer' => false, 'active' => true])->assertHasNoActionErrors();
        Livewire::test(ManageOrganisations::class)->callAction('create', ['name' => 'Neither', 'is_supplier' => false, 'is_customer' => false, 'active' => true])
            ->assertHasActionErrors(['is_supplier']);
        $this->assertTrue(Organisation::query()->where('name', 'Rapid Coaches')->sole()->is_supplier);
        Livewire::test(ManageOrganisations::class)->callTableAction('edit', $this->town, ['name' => 'Municipality of Hilltown', 'is_customer' => true, 'email' => 'mayor@hilltown.example', 'active' => true])
            ->assertHasNoTableActionErrors();
        $this->assertSame('mayor@hilltown.example', $this->town->refresh()->email);

        Livewire::test(ListInvoices::class)->mountAction('single')->fillForm(['recipient' => 'organisation', 'organisation_id' => $this->town->id, 'lines' => [
            ['description' => 'Performance', 'amount' => '1200', 'revenue_account_id' => Account::system('other_income')->id],
        ]])->callMountedAction()->assertHasNoActionErrors();
        $invoice = Invoice::query()->sole();
        $this->assertSame([$this->town->id, null, 120000], [$invoice->organisation_id, $invoice->payer_id, $invoice->total_cents]);
        $this->get('/admin/invoices/'.$invoice->id)->assertOk()->assertSee('Municipality of Hilltown')->assertSee('ATU12345678');

        // The address book is part of the invoicing: it stays when the accounting is switched off.
        Settings::set('use_accounting', '0');
        $this->get('/admin/organisations')->assertOk();

        // Who may only view finance sees the address book but changes nothing.
        $viewer = Person::factory()->create(['locale' => 'en']);
        $viewer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'auditor')->value('id')]);
        $this->actingAs(self::loginAddress($viewer->id, 'auditor@example.org'))->withSession(['two_factor_passed' => true]);
        $this->get('/admin/organisations')->assertOk()->assertDontSee('New organisation');
        Livewire::test(ManageOrganisations::class)->assertActionHidden('create')->assertTableActionHidden('edit', $this->town);
    }

    public function test_rest_and_mcp_keep_the_address_book_and_make_invoices_to_organisations(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['finance:read', 'finance:write'])['plain'];
        $read = ApiToken::issue($this->admin, 'read', ['finance:read'])['plain'];
        Settings::set('use_accounting', '0'); // invoicing only: the address book works anyway

        $this->withToken($read)->postJson('/api/v1/organisations', ['name' => 'Rapid Coaches', 'is_supplier' => true])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/organisations', ['name' => 'Nobody'])->assertUnprocessable()->assertJsonPath('message', 'An organisation is a customer, a supplier or both: choose at least one.');
        $coaches = $this->withToken($token)->postJson('/api/v1/organisations', ['name' => 'Rapid Coaches', 'is_supplier' => true, 'postal_mail' => true])->assertCreated()->json('data');
        $this->assertSame([true, false, true], [$coaches['is_supplier'], $coaches['is_customer'], $coaches['postal_mail']]);
        $this->assertSame(['Municipality of Hilltown'], array_column((array) $this->withToken($read)->getJson('/api/v1/organisations?kind=customer')->assertOk()->json('data'), 'name'));
        $this->withToken($read)->getJson('/api/v1/organisations/Municipality of Hilltown')->assertOk()->assertJsonPath('data.vat_id', 'ATU12345678')->assertJsonPath('data.contact_person', 'Robin Clerk');

        $lines = [['description' => 'Performance', 'amount' => 1200]];
        $this->withToken($token)->postJson('/api/v1/invoices', ['payer' => $this->admin->public_id, 'organisation' => 'Municipality of Hilltown', 'lines' => $lines])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/invoices', ['lines' => $lines])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/invoices', ['organisation' => 'Nobody', 'lines' => $lines])->assertUnprocessable()->assertJsonValidationErrors('organisation');
        $draft = $this->withToken($token)->postJson('/api/v1/invoices', ['organisation' => 'Municipality of Hilltown', 'lines' => $lines])->assertCreated()->json('data');
        $this->assertSame([$this->town->id, 'Municipality of Hilltown', 'ATU12345678', 1200], [$draft['organisation'], $draft['payer'], $draft['payer_vat_id'], $draft['total']]);
        $this->withToken($token)->postJson('/api/v1/invoices/'.$draft['id'].'/issue')->assertOk()->assertJsonPath('sent', true);
        $this->assertSame(1, OutgoingMail::query()->where('organisation_id', $this->town->id)->count());
        $this->assertSame([$draft['id']], array_column((array) $this->withToken($read)->getJson('/api/v1/invoices?organisation='.$this->town->id)->json('data'), 'id'));
        $this->withToken($token)->deleteJson('/api/v1/organisations/Municipality of Hilltown')->assertUnprocessable();

        // MCP: the same, with the scopes of the token.
        $mcp = ApiToken::issue($this->admin, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $call = fn (string $name, array $arguments) => (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text'), true);
        $this->assertSame('Riders Ltd', $call('create_organisation', ['name' => 'Riders Ltd', 'is_customer' => true, 'vat_id' => 'DE123'])['data']['name'] ?? null);
        $this->assertSame('Riders Ltd', $call('create_invoice', ['organisation' => 'Riders Ltd', 'lines' => $lines])['data']['payer'] ?? null);
        $this->assertSame(['Municipality of Hilltown', 'Riders Ltd'], array_column($call('list_organisations', ['kind' => 'customer'])['data'] ?? [], 'name'));
        $this->assertSame('Riders Club', $call('update_organisation', ['organisation' => 'Riders Ltd', 'name' => 'Riders Club'])['data']['name'] ?? null);
    }
}
