<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Support\AccountingFields;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Person;
use App\Models\Refund;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\JournalExport;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Credits;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * 0.33: the field "event" on the lines of a booking – filled from invoices, credit notes, payments, refunds, expense
 * claims and supplier invoices, optional in typed bookings (only an event of the cost centre of the line), shown in the
 * journal, the ledger, the exports and REST/MCP.
 */
class JournalEventsTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Event $camp;

    private Event $weekend;

    private CostCenter $center;

    private Person $payer;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        $period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->center = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $period->costCenters()->attach($this->center->id);
        $series = EventSeries::query()->create(['name' => 'Summer camps', 'cost_center_id' => $this->center->id]);
        $this->camp = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-24 10:00', 'ends_at' => '2027-07-31 16:00', 'event_series_id' => $series->id, 'status' => 'open']);
        $this->weekend = Event::query()->create(['title' => 'Weekend', 'starts_at' => '2027-05-01 10:00', 'ends_at' => '2027-05-02 16:00', 'status' => 'open']);
        $this->payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
    }

    private function invoice(int $cents): Invoice
    {
        $draft = app(Invoices::class)->single($this->payer, [['description' => 'Camp', 'amount_cents' => $cents, 'revenue_account_id' => Account::system('event_income')->id, 'cost_center_id' => $this->center->id]]);
        $draft->update(['event_id' => $this->camp->id]);

        return app(Invoices::class)->issue($draft);
    }

    /** @return list<int|null> the event of every line of the bookings of a kind */
    private function events(string $kind): array
    {
        return array_values(JournalLine::query()->whereHas('entry', fn ($q) => $q->where('kind', $kind))->orderBy('id')->pluck('event_id')
            ->map(fn ($id) => $id !== null ? (int) $id : null)->all());
    }

    private function line(JournalEntry $entry, int $index = 0): JournalLine
    {
        $line = $entry->lines->values()->get($index);
        $this->assertInstanceOf(JournalLine::class, $line);

        return $line;
    }

    public function test_documents_fill_the_event_of_every_line(): void
    {
        $invoice = $this->invoice(40000);
        $this->assertSame([$this->camp->id, $this->camp->id], $this->events('invoice'));
        app(Payments::class)->record($invoice, 40000, Carbon::parse('2027-03-12'));
        $this->assertSame([$this->camp->id, $this->camp->id], $this->events('payment'), 'the event of the invoice it pays');
        app(Invoices::class)->cancel($invoice->refresh(), 'Ill');
        $this->assertSame([$this->camp->id, $this->camp->id], $this->events('credit_note'));
        $refund = Refund::query()->sole();
        app(Credits::class)->markRefunded($refund, Carbon::parse('2027-03-20'));
        $this->assertSame([$this->camp->id, $this->camp->id], $this->events('refund'), 'the event of the payment it pays back');

        // An expense claim and its payout.
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2027-03-01', 'amount_cents' => 4200, 'purpose' => 'Tape', 'event_id' => $this->camp->id]);
        app(ExpenseClaims::class)->approve($claim, $this->admin);
        app(ExpenseClaims::class)->pay([$claim->refresh()], Account::system('cash'), '2027-03-05', by: $this->admin);
        $this->assertSame([$this->camp->id, $this->camp->id], $this->events('expense'));
        $this->assertSame([$this->camp->id, $this->camp->id], $this->events('expense_payout'));
        $this->assertSame($this->center->id, JournalLine::query()->whereHas('entry', fn ($q) => $q->where('kind', 'expense'))->whereNotNull('cost_center_id')->value('cost_center_id'));

        // A supplier invoice names its event: the expense books on the cost centre of the event.
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        $bill = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-1', 'issued_on' => '2027-03-02', 'amount_cents' => 30000, 'account_id' => $food->id,
            'cost_center_id' => CostCenter::default()->id, 'event_id' => $this->camp->id, 'text' => 'Bread']);
        $this->assertSame([$this->camp->id, $this->center->id], [$bill->event_id, $bill->cost_center_id], 'the event wins over the cost centre chosen');
        app(SupplierInvoices::class)->pay([$bill], Account::system('cash'), '2027-03-03', sepa: false, amount: 20000);
        app(SupplierInvoices::class)->cancel($bill->refresh(), '2027-03-04', 'Credit note');
        foreach (['supplier_invoice', 'supplier_payment', 'supplier_cancel'] as $kind) {
            $this->assertSame([$this->camp->id, $this->camp->id], $this->events($kind), $kind);
        }
        $this->expectException(AccountingException::class);
        app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-2', 'issued_on' => '2027-03-02', 'amount_cents' => 100, 'event_id' => 999999, 'text' => 'Nothing']);
    }

    public function test_a_typed_booking_names_an_event_of_the_cost_centre_of_its_line(): void
    {
        $journal = app(Journal::class);
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        // Without a cost centre the one of the event.
        $entry = $journal->post(['date' => '2027-03-01', 'text' => 'Bread'], [['account' => $food, 'debit' => 1500, 'event' => $this->camp], ['account' => 'cash', 'credit' => 1500]]);
        $this->assertSame([$this->center->id, $this->camp->id], [$this->line($entry)->cost_center_id, $this->line($entry)->event_id]);
        // An event without a series belongs to the standard cost centre.
        $entry = $journal->post(['date' => '2027-03-01', 'text' => 'Bread'], [['account' => $food, 'debit' => 1500, 'event' => $this->weekend->id], ['account' => 'cash', 'credit' => 1500]]);
        $this->assertSame(CostCenter::default()->id, $this->line($entry)->cost_center_id);

        $refused = [
            'another cost centre' => [['account' => $food, 'debit' => 100, 'cost_center' => CostCenter::default(), 'event' => $this->camp], ['account' => 'cash', 'credit' => 100]],
            'a balance line' => [['account' => $food, 'debit' => 100], ['account' => 'cash', 'credit' => 100, 'event' => $this->camp]],
            'an unknown event' => [['account' => $food, 'debit' => 100, 'event' => 999999], ['account' => 'cash', 'credit' => 100]],
        ];
        foreach ($refused as $why => $lines) {
            try {
                $journal->post(['date' => '2027-03-01', 'text' => 'Wrong'], $lines);
                $this->fail($why.' must be refused');
            } catch (AccountingException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        // A reversal keeps the event.
        $reversal = $journal->reverse($entry);
        $this->assertSame([$this->weekend->id, null], $reversal->lines->pluck('event_id')->all());

        // Without cost centres every event can be chosen; the line goes on the standard cost centre's place as before.
        $this->assertSame([$this->camp->id], array_keys(AccountingFields::events($this->center->id)));
        $this->assertSame([$this->weekend->id], array_keys(AccountingFields::events(CostCenter::default()->id)));
        Settings::set('use_cost_centers', '0');
        $this->assertCount(2, AccountingFields::events(CostCenter::default()->id));
    }

    public function test_the_pickers_offer_every_event_ahead_and_the_filter_every_booked_one(): void
    {
        // Many events: the one furthest ahead (a deposit years before the camp) is still offered.
        foreach (range(1, 205) as $n) {
            Event::query()->create(['title' => 'Day '.$n, 'starts_at' => Carbon::parse('2027-08-01 10:00')->addDays($n), 'ends_at' => Carbon::parse('2027-08-01 16:00')->addDays($n)]);
        }
        $far = Event::query()->create(['title' => 'Summer camp 2030', 'starts_at' => '2030-07-20 10:00', 'ends_at' => '2030-07-27 16:00']);
        $this->assertArrayHasKey($far->id, AccountingFields::events());
        // An event that ended long ago is no longer offered for new lines, but the filter of the bookings finds what names it.
        $old = Event::query()->create(['title' => 'Summer camp 2025', 'starts_at' => '2025-07-20 10:00', 'ends_at' => '2025-07-27 16:00']);
        app(Journal::class)->post(['date' => '2027-03-01', 'text' => 'Late bill'], [
            ['account' => Account::query()->where('name', 'Food')->value('id'), 'debit' => 500, 'event' => $old->id], ['account' => 'cash', 'credit' => 500],
        ]);
        $this->assertArrayNotHasKey($old->id, AccountingFields::events());
        $this->assertSame([$old->id], array_keys(AccountingFields::bookedEvents()));
    }

    public function test_the_admin_interface_books_and_shows_the_event(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        Livewire::test(ManageJournalEntries::class)->callAction('book', ['date' => '2027-03-01', 'text' => 'Bread', 'lines' => [
            ['account' => $food->id, 'debit' => '15.00', 'credit' => null, 'event' => $this->camp->id],
            ['account' => Account::system('cash')->id, 'debit' => null, 'credit' => '15.00'],
        ]])->assertHasNoActionErrors();
        $entry = JournalEntry::query()->where('kind', 'manual')->sole();
        $this->assertSame([$this->camp->id, $this->center->id], [$this->line($entry)->event_id, $this->line($entry)->cost_center_id]);
        $html = view('filament.accounting.entry', ['entry' => $entry->load('lines.account', 'lines.event')])->render();
        $this->assertStringContainsString('Event: Summer camp 2027', $html);
        Livewire::test(ManageJournalEntries::class)->filterTable('for_event', $this->weekend->id)->assertCanNotSeeTableRecords([$entry])
            ->filterTable('for_event', $this->camp->id)->assertCanSeeTableRecords([$entry]);

        // Ledger and exports.
        $ledger = app(Reports::class)->ledger($food, Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));
        $this->assertStringContainsString('Summer camp 2027', $ledger->rows[1][2]);
        $export = app(JournalExport::class);
        $kasmin = $export->table(Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'), 'kasmin', false);
        $this->assertSame(['Event', 'Summer camp 2027', ''], [end($kasmin['headers']), end($kasmin['rows'][0]), end($kasmin['rows'][1])]);
        $software = $export->table(Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'), 'bmd_datev', false);
        $this->assertSame(['Veranstaltung', 'Summer camp 2027'], [end($software['headers']), end($software['rows'][0])]);
    }

    public function test_rest_and_mcp_book_and_show_the_event_of_a_line(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $lines = [['account' => 'Food', 'debit' => 15, 'event' => $this->camp->public_id], ['account' => 'Cash', 'credit' => 15]];
        $booking = $this->withToken($token)->postJson('/api/v1/accounting/bookings', ['date' => '2027-03-01', 'text' => 'Bread', 'lines' => $lines])->assertCreated();
        $booking->assertJsonPath('data.lines.0.event.id', $this->camp->public_id)->assertJsonPath('data.lines.0.event.title', 'Summer camp 2027')
            ->assertJsonPath('data.lines.0.cost_center.name', 'Summer camp')->assertJsonPath('data.lines.1.event', null);
        $this->withToken($token)->postJson('/api/v1/accounting/bookings', ['date' => '2027-03-01', 'text' => 'Bread', 'lines' => [
            ['account' => 'Food', 'debit' => 15, 'event' => 'nope'], ['account' => 'Cash', 'credit' => 15]]])->assertJsonValidationErrors('lines.0.event');
        $this->withToken($token)->postJson('/api/v1/accounting/bookings', ['date' => '2027-03-01', 'text' => 'Bread', 'lines' => [
            ['account' => 'Food', 'debit' => 15, 'event' => $this->camp->public_id, 'cost_center' => 'General'], ['account' => 'Cash', 'credit' => 15]]])->assertUnprocessable();
        $this->assertSame(1, (int) $this->withToken($token)->getJson('/api/v1/accounting/bookings?event='.$this->camp->public_id)->assertOk()->json('meta.total'));
        $this->assertSame(0, (int) $this->withToken($token)->getJson('/api/v1/accounting/bookings?event='.$this->weekend->public_id)->assertOk()->json('meta.total'));

        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $this->withToken($token)->postJson('/api/v1/accounting/supplier-invoices', ['supplier' => $lodge->id, 'number' => 'L-1', 'issued_on' => '2027-03-02', 'amount' => 300,
            'account' => 'Food', 'event' => $this->camp->public_id, 'text' => 'Bread'])->assertCreated()->assertJsonPath('data.event.title', 'Summer camp 2027')
            ->assertJsonPath('data.cost_center.name', 'Summer camp');
        $this->withToken($token)->postJson('/api/v1/accounting/supplier-invoices', ['supplier' => $lodge->id, 'number' => 'L-2', 'issued_on' => '2027-03-02', 'amount' => 300,
            'event' => 'nope', 'text' => 'Bread'])->assertJsonValidationErrors('event');

        $mcp = ApiToken::issue($this->admin, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $call = fn (string $name, array $arguments) => (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text'), true);
        $made = $call('create_booking', ['date' => '2027-03-03', 'text' => 'Milk', 'lines' => [['account' => 'Food', 'debit' => 5, 'event' => $this->camp->public_id], ['account' => 'Cash', 'credit' => 5]]]);
        $this->assertSame('Summer camp 2027', $made['data']['lines'][0]['event']['title'] ?? null);
        $this->assertCount(3, $call('list_bookings', ['event' => $this->camp->public_id])['data'] ?? []);
    }

    public function test_an_event_named_by_bookings_is_not_deleted(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->weekend->getRouteKey()])->assertActionVisible('delete');
        app(Journal::class)->post(['date' => '2027-03-01', 'text' => 'Bread'], [['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 500, 'event' => $this->weekend],
            ['account' => 'cash', 'credit' => 500]]);
        Livewire::test(EditEvent::class, ['record' => $this->weekend->getRouteKey()])->assertActionHidden('delete');
        $this->expectException(AccountingException::class);
        $this->weekend->delete();
    }

    /** Documents that are not booked yet name the event as well: they book with it later (a deleted one would make them fail). */
    public function test_an_event_named_by_documents_not_booked_yet_is_not_deleted(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        // Before the start of the accounting: entered, not booked.
        $invoice = app(SupplierInvoices::class)->enter($lodge, ['number' => 'H-1', 'issued_on' => '2026-12-20', 'amount_cents' => 5000, 'text' => 'House',
            'account_id' => Account::query()->where('name', 'Accommodation')->value('id'), 'event_id' => $this->weekend->id]);
        $this->assertFalse(JournalLine::query()->where('event_id', $this->weekend->id)->exists());
        Livewire::test(EditEvent::class, ['record' => $this->weekend->getRouteKey()])->assertActionHidden('delete');
        $this->assertThrows(fn () => $this->weekend->delete(), AccountingException::class, 'supplier invoices or expense claims');
        $invoice->forceFill(['event_id' => null])->save();

        // A claim waiting for its decision.
        $claim = app(ExpenseClaims::class)->submit($this->payer, ['date' => '2027-03-01', 'amount_cents' => 900, 'purpose' => 'Glue', 'event_id' => $this->weekend->id]);
        $this->assertFalse(JournalLine::query()->where('event_id', $this->weekend->id)->exists());
        $this->assertTrue(Event::namedByAccounting($this->weekend->id));
        $claim->forceFill(['event_id' => null])->save();
        $this->assertFalse(Event::namedByAccounting($this->weekend->id));
        $this->weekend->delete();
        $this->assertNull(Event::query()->find($this->weekend->id));
    }
}
